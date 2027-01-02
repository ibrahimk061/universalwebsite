<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Integrations\Models\Integration;
use App\Domain\Payments\Exceptions\PaymentException;
use App\Domain\Payments\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * bKash Tokenized Checkout (v1.2.0-beta), "checkout without agreement"
 * (mode 0011): grant token → create → customer approves on bKash →
 * callback → execute (or query status). Keys: Integrations → Payment.
 */
final class BkashGateway implements PaymentGateway
{
    public const SANDBOX_URL = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';

    public const LIVE_URL = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

    public function __construct(private readonly Integration $integration) {}

    public function start(Payment $payment, string $callbackUrl): GatewayCheckout
    {
        $order = $payment->order;
        $data = $this->call('/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => $order->reference,
            'callbackURL' => $callbackUrl,
            'amount' => Amount::toDecimal($payment->amount),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => self::invoice($payment),
        ]);
        if (! isset($data['paymentID'], $data['bkashURL']) || ! is_string($data['bkashURL']) || ! str_starts_with($data['bkashURL'], 'https://')) {
            throw new PaymentException('bKash did not start the payment: '.self::message($data));
        }

        return new GatewayCheckout((string) $data['paymentID'], $data['bkashURL']);
    }

    public function complete(Payment $payment, array $query): GatewayResult
    {
        if (($query['status'] ?? null) === 'success') {
            try {
                $data = $this->call('/tokenized/checkout/execute', ['paymentID' => $payment->gateway_payment_id], allowError: true);
                if (($data['statusCode'] ?? null) === '0000' && isset($data['transactionStatus'])) {
                    return $this->result($payment, $data);
                }
            } catch (PaymentException) {
                // Timeout or an "already executed" answer: the status query below says what really happened.
            }
        }

        return $this->check($payment);
    }

    public function check(Payment $payment): GatewayResult
    {
        $data = $this->call('/tokenized/checkout/payment/status', ['paymentID' => $payment->gateway_payment_id], allowError: true);

        return $this->result($payment, $data);
    }

    public function ping(): string
    {
        $this->token(fresh: true);

        return 'Connected to bKash ('.($this->integration->setting('environment') === 'live' ? 'live' : 'sandbox').').';
    }

    /** @param  array<string, mixed>  $data */
    private function result(Payment $payment, array $data): GatewayResult
    {
        $raw = array_intersect_key($data, array_flip(['statusCode', 'statusMessage', 'paymentID', 'trxID', 'transactionStatus', 'amount', 'currency', 'merchantInvoiceNumber', 'paymentExecuteTime']));
        $status = (string) ($data['transactionStatus'] ?? '');
        if ($status === 'Completed') {
            if (($data['merchantInvoiceNumber'] ?? self::invoice($payment)) !== self::invoice($payment) || ($data['paymentID'] ?? $payment->gateway_payment_id) !== $payment->gateway_payment_id) {
                return new GatewayResult(GatewayResult::FAILED, message: 'bKash answered for a different payment.', raw: $raw);
            }

            return new GatewayResult(GatewayResult::PAID, Amount::toPaisa($data['amount'] ?? null), isset($data['trxID']) ? (string) $data['trxID'] : null,
                payerAccount: isset($data['customerMsisdn']) ? self::mask((string) $data['customerMsisdn']) : null, raw: $raw);
        }

        return match ($status) {
            'Cancelled' => new GatewayResult(GatewayResult::CANCELLED, message: 'Payment was cancelled on bKash.', raw: $raw),
            'Failed', 'Expired', 'Declined' => new GatewayResult(GatewayResult::FAILED, message: 'bKash: '.self::message($data), raw: $raw),
            default => GatewayResult::pending('bKash: '.self::message($data), $raw),
        };
    }

    /** @return array<string, mixed> */
    private function call(string $path, array $body, bool $allowError = false): array
    {
        $data = $this->post($path, $body, $this->token());
        if (in_array($data['statusCode'] ?? null, ['2079', '9999'], true) || ($data['message'] ?? null) === 'Unauthorized') {
            // Token revoked or expired early: get a new one once.
            $data = $this->post($path, $body, $this->token(fresh: true));
        }
        if (! $allowError && ($data['statusCode'] ?? null) !== '0000') {
            throw new PaymentException('bKash: '.self::message($data));
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function post(string $path, array $body, string $token): array
    {
        try {
            $res = Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(30)
                ->withHeaders(['Authorization' => $token, 'X-App-Key' => $this->secret('app_key')])
                ->post($path, $body);
        } catch (ConnectionException) {
            throw new PaymentException('Could not reach bKash. Please try again.');
        }

        return (array) ($res->json() ?? []);
    }

    private function token(bool $fresh = false): string
    {
        $key = 'payments:bkash:token:'.hash('sha256', $this->baseUrl().'|'.$this->secret('app_key').'|'.$this->secret('username'));
        if ($fresh) {
            Cache::forget($key);
        }

        return Cache::remember($key, now()->addMinutes(50), function () {
            try {
                $res = Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(30)
                    ->withHeaders(['username' => $this->secret('username'), 'password' => $this->secret('password')])
                    ->post('/tokenized/checkout/token/grant', ['app_key' => $this->secret('app_key'), 'app_secret' => $this->secret('app_secret')]);
            } catch (ConnectionException) {
                throw new PaymentException('Could not reach bKash. Please try again.');
            }
            $data = (array) ($res->json() ?? []);
            if (! isset($data['id_token']) || ! is_string($data['id_token'])) {
                throw new PaymentException('bKash refused the merchant keys. Check Integrations → Payment gateways → bKash.');
            }

            return $data['id_token'];
        });
    }

    private function baseUrl(): string
    {
        return $this->integration->setting('environment') === 'live' ? self::LIVE_URL : self::SANDBOX_URL;
    }

    private function secret(string $key): string
    {
        return (string) $this->integration->credential($key);
    }

    public static function invoice(Payment $payment): string
    {
        return $payment->order->reference.'-'.$payment->id;
    }

    private static function mask(string $msisdn): string
    {
        return strlen($msisdn) > 6 ? substr($msisdn, 0, 3).str_repeat('*', strlen($msisdn) - 6).substr($msisdn, -3) : '***';
    }

    /** @param  array<string, mixed>  $data */
    private static function message(array $data): string
    {
        $m = $data['statusMessage'] ?? $data['errorMessage'] ?? $data['message'] ?? 'no answer';

        return mb_substr(is_string($m) ? $m : 'unexpected answer', 0, 200);
    }
}
