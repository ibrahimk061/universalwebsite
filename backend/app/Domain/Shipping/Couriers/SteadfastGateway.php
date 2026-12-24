<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Steadfast Courier merchant API (portal.packzy.com/api/v1), as used by the
 * owner's FlowTech store: Api-Key + Secret-Key headers, create_order,
 * status_by_cid, get_balance. Keys come from Integrations → Courier.
 */
final class SteadfastGateway implements CourierGateway
{
    public const DEFAULT_BASE_URL = 'https://portal.packzy.com/api/v1';

    public function __construct(private readonly Integration $integration) {}

    public function book(CourierParcel $p): CourierBooking
    {
        $data = $this->send('post', '/create_order', [
            'invoice' => $p->invoice,
            'recipient_name' => mb_substr($p->recipientName, 0, 100),
            'recipient_phone' => $p->recipientPhone,
            'recipient_address' => mb_substr($p->recipientAddress, 0, 250),
            'cod_amount' => $p->codAmount / 100,
            'note' => $p->note === null ? '' : mb_substr($p->note, 0, 500),
        ]);
        $c = (array) ($data['consignment'] ?? []);
        if (! isset($c['consignment_id'], $c['tracking_code'])) {
            throw new CourierException('Steadfast did not return a consignment: '.self::message($data));
        }

        return new CourierBooking((string) $c['consignment_id'], (string) $c['tracking_code'], isset($c['status']) ? (string) $c['status'] : null, $c);
    }

    public function status(string $consignmentId): string
    {
        $data = $this->send('get', '/status_by_cid/'.rawurlencode($consignmentId));
        $status = $data['delivery_status'] ?? null;
        if (! is_string($status) || $status === '') {
            throw new CourierException('Steadfast did not return a status: '.self::message($data));
        }

        return $status;
    }

    public function ping(): string
    {
        $data = $this->send('get', '/get_balance');

        return 'Connected. Balance: '.($data['current_balance'] ?? '?');
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, array $body = []): array
    {
        try {
            /** @var Response $res */
            $res = $this->client()->{$method}($path, $method === 'get' ? null : $body);
        } catch (ConnectionException) {
            throw new CourierException('Could not reach Steadfast. Try again in a minute.');
        }
        $data = (array) ($res->json() ?? []);
        if ($res->status() === 401 || $res->status() === 403) {
            throw new CourierException('Steadfast refused the API keys. Check Integrations → Steadfast.');
        }
        if (! $res->successful() || (isset($data['status']) && (int) $data['status'] >= 400)) {
            throw new CourierException('Steadfast: '.self::message($data, $res->status()));
        }

        return $data;
    }

    private function client(): PendingRequest
    {
        $key = $this->integration->credential('api_key');
        $secret = $this->integration->credential('secret_key');
        if (! $key || ! $secret) {
            throw new CourierException('Add the Steadfast API key and secret key in Integrations first.');
        }
        $base = rtrim($this->integration->setting('base_url') ?: $this->integration->credential('base_url') ?: self::DEFAULT_BASE_URL, '/');

        return Http::baseUrl($base)->acceptJson()->asJson()->timeout(20)->connectTimeout(8)
            ->withHeaders(['Api-Key' => $key, 'Secret-Key' => $secret]);
    }

    /** @param array<string, mixed> $data */
    private static function message(array $data, ?int $http = null): string
    {
        $msg = $data['message'] ?? null;
        if (isset($data['errors']) && is_array($data['errors'])) {
            $msg = collect($data['errors'])->flatten()->filter(fn ($v) => is_string($v))->implode(' ');
        }

        return mb_substr(is_string($msg) && $msg !== '' ? $msg : 'unexpected answer'.($http ? " (HTTP {$http})" : ''), 0, 300);
    }
}
