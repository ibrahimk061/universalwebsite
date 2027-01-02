<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Integrations\Models\Integration;
use App\Domain\Payments\Exceptions\PaymentException;
use App\Domain\Payments\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Nagad online payment (merchant checkout API): initialize → complete →
 * customer pays on Nagad → callback → verify/payment. Each request carries
 * "sensitiveData" encrypted with Nagad's public key and signed with the
 * merchant's private key (SHA256withRSA); Nagad's answers are decrypted
 * with the merchant key and their signature checked with Nagad's key.
 */
final class NagadGateway implements PaymentGateway
{
    public const SANDBOX_URL = 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs';

    public const LIVE_URL = 'https://api.mynagad.com/api/dfs';

    public function __construct(private readonly Integration $integration, private readonly ?string $clientIp = null) {}

    public function start(Payment $payment, string $callbackUrl): GatewayCheckout
    {
        $merchantId = $this->merchantId();
        $orderId = self::orderId($payment);
        $challenge = Str::lower(Str::random(40));
        $dateTime = Carbon::now('Asia/Dhaka')->format('YmdHis');

        $init = $this->send('post', '/check-out/initialize/'.rawurlencode($merchantId).'/'.rawurlencode($orderId), [
            'dateTime' => $dateTime,
            ...$this->sealed(['merchantId' => $merchantId, 'datetime' => $dateTime, 'orderId' => $orderId, 'challenge' => $challenge]),
        ]);
        $answer = $this->open($init);
        $referenceId = $answer['paymentReferenceId'] ?? null;
        if (! is_string($referenceId) || $referenceId === '' || ! is_string($answer['challenge'] ?? null)) {
            throw new PaymentException('Nagad did not start the payment.');
        }

        $done = $this->send('post', '/check-out/complete/'.rawurlencode($referenceId), [
            ...$this->sealed([
                'merchantId' => $merchantId, 'orderId' => $orderId, 'currencyCode' => '050',
                'amount' => Amount::toDecimal($payment->amount), 'challenge' => $answer['challenge'],
            ]),
            'merchantCallbackURL' => $callbackUrl,
            'additionalMerchantInfo' => (object) [],
        ]);
        $url = $done['callBackUrl'] ?? null;
        if (($done['status'] ?? null) !== 'Success' || ! is_string($url) || ! preg_match('#^https?://#', $url)) {
            throw new PaymentException('Nagad did not start the payment: '.self::message($done));
        }

        return new GatewayCheckout($referenceId, $url);
    }

    public function complete(Payment $payment, array $query): GatewayResult
    {
        // The callback's "status" is only a hint; verify/payment is the answer we record.
        return $this->check($payment);
    }

    public function check(Payment $payment): GatewayResult
    {
        $data = $this->send('get', '/verify/payment/'.rawurlencode((string) $payment->gateway_payment_id));
        $raw = array_intersect_key($data, array_flip(['merchantId', 'orderId', 'paymentRefId', 'amount', 'orderDateTime', 'issuerPaymentDateTime', 'issuerPaymentRefNo', 'status', 'statusCode', 'cancelIssuerDateTime']));
        $status = (string) ($data['status'] ?? '');

        if ($status === 'Success' && ($data['statusCode'] ?? '000') === '000') {
            if (($data['orderId'] ?? null) !== self::orderId($payment) || ($data['merchantId'] ?? $this->merchantId()) !== $this->merchantId()) {
                return new GatewayResult(GatewayResult::FAILED, message: 'Nagad answered for a different payment.', raw: $raw);
            }

            return new GatewayResult(GatewayResult::PAID, Amount::toPaisa($data['amount'] ?? null), isset($data['issuerPaymentRefNo']) ? (string) $data['issuerPaymentRefNo'] : null,
                payerAccount: isset($data['clientMobileNo']) ? (string) $data['clientMobileNo'] : null, raw: $raw);
        }

        return match ($status) {
            'Aborted', 'Cancelled' => new GatewayResult(GatewayResult::CANCELLED, message: 'Payment was cancelled on Nagad.', raw: $raw),
            'Failed', 'Rejected', 'Fraud', 'Expired' => new GatewayResult(GatewayResult::FAILED, message: 'Nagad: '.self::message($data), raw: $raw),
            default => GatewayResult::pending('Nagad: '.self::message($data), $raw),
        };
    }

    public function ping(): string
    {
        // No read-only Nagad call exists; check the keys can encrypt and sign.
        $this->sealed(['merchantId' => $this->merchantId(), 'ping' => '1']);

        return 'Nagad keys look valid ('.($this->integration->setting('environment') === 'live' ? 'live' : 'sandbox').'). A real payment test confirms the connection.';
    }

    /**
     * @param  array<string, string>  $plain
     * @return array{sensitiveData: string, signature: string}
     */
    private function sealed(array $plain): array
    {
        $json = json_encode($plain, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        if (! openssl_public_encrypt($json, $encrypted, $this->key('pg_public_key', public: true), OPENSSL_PKCS1_PADDING)) {
            throw new PaymentException('The Nagad public key is not valid. Check Integrations → Payment gateways → Nagad.');
        }
        if (! openssl_sign($json, $signature, $this->key('merchant_private_key', public: false), OPENSSL_ALGO_SHA256)) {
            throw new PaymentException('The merchant private key is not valid. Check Integrations → Payment gateways → Nagad.');
        }

        return ['sensitiveData' => base64_encode($encrypted), 'signature' => base64_encode($signature)];
    }

    /**
     * Decrypts and checks a signed Nagad answer.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function open(array $data): array
    {
        $cipher = base64_decode((string) ($data['sensitiveData'] ?? ''), true);
        $signature = base64_decode((string) ($data['signature'] ?? ''), true);
        if ($cipher === false || $signature === false || $cipher === ''
            || ! openssl_private_decrypt($cipher, $json, $this->key('merchant_private_key', public: false), OPENSSL_PKCS1_PADDING)) {
            throw new PaymentException('Nagad did not start the payment: '.self::message($data));
        }
        if (openssl_verify($json, $signature, $this->key('pg_public_key', public: true), OPENSSL_ALGO_SHA256) !== 1) {
            throw new PaymentException('Nagad\'s answer had an invalid signature, so it was not used.');
        }

        return (array) json_decode($json, true);
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, array $body = []): array
    {
        try {
            $request = Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(30)->withHeaders([
                'X-KM-Api-Version' => 'v-0.2.0',
                'X-KM-IP-V4' => $this->clientIp ?? '127.0.0.1',
                'X-KM-Client-Type' => 'PC_WEB',
            ]);
            $res = $method === 'get' ? $request->get($path) : $request->post($path, $body);
        } catch (ConnectionException) {
            throw new PaymentException('Could not reach Nagad. Please try again.');
        }

        return (array) ($res->json() ?? []);
    }

    private function key(string $name, bool $public): \OpenSSLAsymmetricKey
    {
        $value = trim((string) $this->integration->credential($name));
        if (! str_contains($value, '-----BEGIN')) {
            $body = chunk_split(preg_replace('/\s+/', '', $value) ?? '', 64, "\n");
            $value = $public ? "-----BEGIN PUBLIC KEY-----\n{$body}-----END PUBLIC KEY-----" : "-----BEGIN PRIVATE KEY-----\n{$body}-----END PRIVATE KEY-----";
        }
        $key = $public ? openssl_pkey_get_public($value) : openssl_pkey_get_private($value);
        if ($key === false) {
            throw new PaymentException($public ? 'The Nagad public key is not valid.' : 'The merchant private key is not valid.');
        }

        return $key;
    }

    private function merchantId(): string
    {
        $id = (string) $this->integration->setting('merchant_id');
        if ($id === '') {
            throw new PaymentException('Nagad merchant ID is missing. Check Integrations → Payment gateways → Nagad.');
        }

        return $id;
    }

    private function baseUrl(): string
    {
        return $this->integration->setting('environment') === 'live' ? self::LIVE_URL : self::SANDBOX_URL;
    }

    /** Letters and digits only, unique per attempt. */
    public static function orderId(Payment $payment): string
    {
        return str_replace('-', '', $payment->order->reference).'P'.$payment->id;
    }

    /** @param  array<string, mixed>  $data */
    private static function message(array $data): string
    {
        $m = $data['message'] ?? $data['reason'] ?? $data['status'] ?? 'no answer';

        return mb_substr(is_string($m) ? $m : 'unexpected answer', 0, 200);
    }
}
