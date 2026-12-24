<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Integrations\Models\Integration;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Pathao Courier merchant API ("aladdin"), as used by the owner's FlowTech
 * store: password-grant token, POST /orders, GET /orders/{id}/info,
 * city-list / zone-list. Keys come from Integrations → Courier → Pathao.
 *
 * City and zone are matched from the order's district and police station
 * when the names match Pathao's lists; otherwise they are left out and
 * Pathao reads the area from the address text.
 */
final class PathaoGateway implements CourierGateway
{
    public const LIVE_URL = 'https://api-hermes.pathao.com';

    public const SANDBOX_URL = 'https://courier-api-sandbox.pathao.com';

    public function __construct(private readonly Integration $integration) {}

    public function book(CourierParcel $p): CourierBooking
    {
        $storeId = $this->integration->setting('store_id') ?? throw new CourierException('Add the Pathao store ID in Integrations first.');
        $body = [
            'store_id' => (int) $storeId,
            'merchant_order_id' => $p->invoice,
            'recipient_name' => mb_substr($p->recipientName, 0, 100),
            'recipient_phone' => $p->recipientPhone,
            'recipient_address' => mb_substr($p->recipientAddress, 0, 220),
            'delivery_type' => (int) ($this->integration->setting('delivery_type') ?? 48) === 12 ? 12 : 48,
            'item_type' => 2, // parcel
            'item_quantity' => 1,
            'item_weight' => (float) ($this->integration->setting('item_weight') ?? 0.5),
            'amount_to_collect' => (int) round($p->codAmount / 100), // Pathao takes whole taka
            'item_description' => 'Order '.$p->invoice,
            'special_instruction' => $p->note === null ? '' : mb_substr($p->note, 0, 250),
        ];
        [$city, $zone] = $this->locate($p->district, $p->policeStation);
        if ($city !== null) {
            $body['recipient_city'] = $city;
            if ($zone !== null) {
                $body['recipient_zone'] = $zone;
            }
        }

        $data = (array) ($this->send('post', '/aladdin/api/v1/orders', $body)['data'] ?? []);
        if (! isset($data['consignment_id'])) {
            throw new CourierException('Pathao did not return a consignment.');
        }
        $cid = (string) $data['consignment_id'];

        return new CourierBooking($cid, $cid, isset($data['order_status']) ? self::normalise((string) $data['order_status']) : null, $data);
    }

    public function status(string $consignmentId): string
    {
        $data = (array) ($this->send('get', '/aladdin/api/v1/orders/'.rawurlencode($consignmentId).'/info')['data'] ?? []);
        $status = $data['order_status_slug'] ?? $data['order_status'] ?? null;
        if (! is_string($status) || $status === '') {
            throw new CourierException('Pathao did not return a status.');
        }

        return self::normalise($status);
    }

    public function ping(): string
    {
        $stores = $this->send('get', '/aladdin/api/v1/stores')['data']['data'] ?? [];
        $storeId = $this->integration->setting('store_id');
        $store = collect(is_array($stores) ? $stores : [])->first(fn ($s) => is_array($s) && (string) ($s['store_id'] ?? '') === (string) $storeId);

        return $store !== null
            ? 'Connected. Store: '.($store['store_name'] ?? $storeId)
            : 'Connected, but store ID '.($storeId ?? '(empty)').' was not found in this Pathao account.';
    }

    /** "Partial Delivery" / "partial-delivery" → "partial_delivery". */
    public static function normalise(string $status): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower($status)), '_');
    }

    /** @return array{0: ?int, 1: ?int} Pathao city id and zone id, when names match. */
    private function locate(?string $district, ?string $policeStation): array
    {
        if ($district === null || $district === '') {
            return [null, null];
        }
        try {
            $cities = $this->lookup('cities', '/aladdin/api/v1/city-list', 'city_id', 'city_name');
            $city = $cities[self::key($district)] ?? $cities[self::key(self::ALIASES[self::key($district)] ?? '')] ?? null;
            if ($city === null) {
                return [null, null];
            }
            $zones = $policeStation ? $this->lookup('zones-'.$city, "/aladdin/api/v1/cities/{$city}/zone-list", 'zone_id', 'zone_name') : [];

            return [$city, $zones[self::key((string) $policeStation)] ?? null];
        } catch (CourierException) {
            return [null, null]; // lists are a nicety; Pathao can still parse the address
        }
    }

    /** Spellings in our district list that differ from Pathao's. */
    private const ALIASES = ['jashore' => 'jessore', 'chattogram' => 'chittagong', 'cumilla' => 'comilla', 'barishal' => 'barisal', 'bogura' => 'bogra'];

    /** @return array<string, int> lower-case name => id, cached for a day */
    private function lookup(string $name, string $path, string $idKey, string $nameKey): array
    {
        return Cache::remember('pathao:'.$this->baseUrl().':'.$name, now()->addDay(), function () use ($path, $idKey, $nameKey) {
            $rows = $this->send('get', $path)['data']['data'] ?? [];
            $out = [];
            foreach (is_array($rows) ? $rows : [] as $row) {
                if (is_array($row) && isset($row[$idKey], $row[$nameKey])) {
                    $out[self::key((string) $row[$nameKey])] = (int) $row[$idKey];
                }
            }

            return $out;
        });
    }

    private static function key(string $name): string
    {
        return (string) preg_replace('/[^a-z]/', '', mb_strtolower($name));
    }

    /** @return array<string, mixed> */
    private function send(string $method, string $path, array $body = []): array
    {
        try {
            $request = Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(20)->connectTimeout(8)->withToken($this->token());
            /** @var Response $res */
            $res = $method === 'get' ? $request->get($path) : $request->post($path, $body);
        } catch (ConnectionException) {
            throw new CourierException('Could not reach Pathao. Try again in a minute.');
        }
        $data = (array) ($res->json() ?? []);
        if ($res->status() === 401) {
            Cache::forget($this->tokenKey());
            throw new CourierException('Pathao refused the login. Check Integrations → Pathao.');
        }
        if (! $res->successful()) {
            throw new CourierException('Pathao: '.self::message($data, $res->status()));
        }

        return $data;
    }

    private function token(): string
    {
        $creds = $this->credentials();

        $cached = Cache::get($this->tokenKey());
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }
        try {
            $res = Http::baseUrl($this->baseUrl())->acceptJson()->asJson()->timeout(20)->connectTimeout(8)
                ->post('/aladdin/api/v1/issue-token', $creds + ['grant_type' => 'password']);
        } catch (ConnectionException) {
            throw new CourierException('Could not reach Pathao. Try again in a minute.');
        }
        $data = (array) ($res->json() ?? []);
        $token = $data['access_token'] ?? null;
        if (! $res->successful() || ! is_string($token) || $token === '') {
            throw new CourierException('Pathao refused the login. Check Integrations → Pathao. '.self::message($data, $res->status()));
        }
        $ttl = max(60, (int) ($data['expires_in'] ?? 3600) - 300);
        Cache::put($this->tokenKey(), $token, $ttl);

        return $token;
    }

    /** @return array{client_id: string, client_secret: string, username: string, password: string} */
    private function credentials(): array
    {
        $c = [
            'client_id' => $this->integration->credential('client_id'),
            'client_secret' => $this->integration->credential('client_secret'),
            'username' => $this->integration->setting('username'),
            'password' => $this->integration->credential('password'),
        ];
        if (in_array(null, $c, true) || in_array('', $c, true)) {
            throw new CourierException('Add the Pathao client ID, client secret, username and password in Integrations first.');
        }

        return $c;
    }

    /** Changes whenever any credential or the environment changes, so a new key never uses an old token. */
    private function tokenKey(): string
    {
        return 'pathao:token:'.hash('sha256', $this->baseUrl().'|'.implode('|', $this->credentials()));
    }

    private function baseUrl(): string
    {
        return $this->integration->setting('environment') === 'live' ? self::LIVE_URL : self::SANDBOX_URL;
    }

    /** @param array<string, mixed> $data */
    private static function message(array $data, int $http): string
    {
        $msg = $data['message'] ?? null;
        if (isset($data['errors']) && is_array($data['errors'])) {
            $msg = trim((is_string($msg) ? $msg.' ' : '').collect($data['errors'])->flatten()->filter(fn ($v) => is_string($v))->implode(' '));
        }

        return mb_substr(is_string($msg) && $msg !== '' ? $msg : "unexpected answer (HTTP {$http})", 0, 300);
    }
}
