<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Carrybee merchant API v2, as used by the owner's FlowTech store:
 * Client-ID / Client-Secret / Client-Context headers, POST /orders,
 * POST /address-details to find city and zone from the address,
 * GET /orders/{id}/details, GET /stores for "Test connection".
 */
final class CarrybeeGateway implements CourierGateway
{
    public const DEFAULT_BASE_URL = 'https://developers.carrybee.com';

    /** Carrybee's limit on the amount to collect, in taka. */
    public const MAX_COLLECTABLE_TAKA = 100000;

    public function __construct(private readonly Integration $integration) {}

    public function book(CourierParcel $p): CourierBooking
    {
        $storeId = $this->integration->setting('store_id') ?? throw new CourierException('Add the Carrybee pickup store ID in Integrations first.');
        $cod = (int) round($p->codAmount / 100); // whole taka
        if ($cod > self::MAX_COLLECTABLE_TAKA) {
            throw new CourierException('Carrybee can collect at most '.number_format(self::MAX_COLLECTABLE_TAKA).' Tk per parcel. Book this order another way.');
        }
        if (mb_strlen(trim($p->recipientAddress)) < 10) {
            throw new CourierException('Carrybee needs a delivery address of at least 10 characters.');
        }
        $address = mb_substr($p->recipientAddress, 0, 200);
        [$city, $zone] = $this->locate($address);

        $body = [
            'store_id' => (string) $storeId,
            'merchant_order_id' => mb_substr($p->invoice, 0, 49),
            'delivery_type' => (int) ($this->integration->setting('delivery_type') ?? 1) === 2 ? 2 : 1,
            'product_type' => 1, // parcel
            'recipient_name' => mb_substr($p->recipientName, 0, 99),
            'recipient_phone' => $p->recipientPhone,
            'recipient_address' => $address,
            'city_id' => $city,
            'zone_id' => $zone,
            'item_weight' => min(25000, max(1, (int) ($this->integration->setting('item_weight') ?? 500))),
            'item_quantity' => min(200, max(1, $p->itemQuantity)),
            'collectable_amount' => $cod,
            'product_description' => mb_substr('Order '.$p->invoice, 0, 250),
        ];
        if ($p->note !== null && trim($p->note) !== '') {
            $body['special_instruction'] = mb_substr($p->note, 0, 250);
        }

        $order = (array) ($this->send('post', '/api/v2/orders', $body)['data']['order'] ?? []);
        if (! isset($order['consignment_id'])) {
            throw new CourierException('Carrybee did not return a consignment.');
        }
        $cid = (string) $order['consignment_id'];

        return new CourierBooking($cid, $cid, 'created', $order);
    }

    public function status(string $consignmentId): string
    {
        $data = (array) ($this->send('get', '/api/v2/orders/'.rawurlencode($consignmentId).'/details')['data'] ?? []);
        $status = $data['transfer_status'] ?? null;
        if (! is_string($status) || $status === '') {
            throw new CourierException('Carrybee did not return a status.');
        }

        return PathaoGateway::normalise($status);
    }

    public function ping(): string
    {
        $stores = $this->send('get', '/api/v2/stores')['data']['stores'] ?? [];
        $storeId = $this->integration->setting('store_id');
        $store = collect(is_array($stores) ? $stores : [])->first(fn ($s) => is_array($s) && (string) ($s['id'] ?? '') === (string) $storeId);

        return $store !== null
            ? 'Connected. Pickup store: '.($store['name'] ?? $storeId)
            : 'Connected, but pickup store ID '.($storeId ?? '(empty)').' was not found in this Carrybee account.';
    }

    /** @return array{0: int, 1: int} */
    private function locate(string $address): array
    {
        try {
            $data = $this->send('post', '/api/v2/address-details', ['query' => $address])['data'] ?? null;
        } catch (CourierException $e) {
            if (str_contains($e->getMessage(), 'refused') || str_contains($e->getMessage(), 'reach')) {
                throw $e;
            }
            $data = null;
        }
        if (! is_array($data) || empty($data['city_id']) || empty($data['zone_id'])) {
            throw new CourierException('Carrybee could not find the city and zone from the address. Check the address has the area and district.');
        }

        return [(int) $data['city_id'], (int) $data['zone_id']];
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, array $body = []): array
    {
        try {
            /** @var Response $res */
            $res = $method === 'get' ? $this->client()->get($path) : $this->client()->post($path, $body);
        } catch (ConnectionException) {
            throw new CourierException('Could not reach Carrybee. Try again in a minute.');
        }
        $data = (array) ($res->json() ?? []);
        if ($res->status() === 401 || $res->status() === 403) {
            throw new CourierException('Carrybee refused the API keys. Check Integrations → Carrybee.');
        }
        if (! $res->successful() || ($data['error'] ?? false) === true) {
            throw new CourierException('Carrybee: '.self::message($data, $res->status()));
        }

        return $data;
    }

    private function client(): PendingRequest
    {
        $id = $this->integration->credential('client_id');
        $secret = $this->integration->credential('client_secret');
        $context = $this->integration->credential('client_context');
        if (! $id || ! $secret || ! $context) {
            throw new CourierException('Add the Carrybee client ID, client secret and client context in Integrations first.');
        }

        return Http::baseUrl(rtrim($this->integration->setting('base_url') ?? self::DEFAULT_BASE_URL, '/'))
            ->acceptJson()->asJson()->timeout(20)->connectTimeout(8)
            ->withHeaders(['Client-ID' => $id, 'Client-Secret' => $secret, 'Client-Context' => $context]);
    }

    /** @param array<string, mixed> $data */
    private static function message(array $data, int $http): string
    {
        $msg = $data['message'] ?? null;
        if (isset($data['errors']) && is_array($data['errors'])) {
            $msg = collect($data['errors'])->map(fn ($v, $k) => $k.': '.(is_array($v) ? implode(', ', array_filter($v, 'is_string')) : (string) $v))->implode('; ');
        }

        return mb_substr(is_string($msg) && $msg !== '' ? $msg : "unexpected answer (HTTP {$http})", 0, 300);
    }
}
