<?php

namespace App\Domain\Integrations\Services;

use App\Domain\Integrations\Jobs\SendGa4Refund;
use App\Domain\Integrations\Jobs\SendMetaPurchase;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Support\Money\Money;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Server-side tracking (P1-11b, docs/TRACKING.md §3):
 * - Meta Conversions API "Purchase" with the order reference as event_id, so
 *   Meta de-duplicates it with the browser Pixel event.
 * - GA4 Measurement Protocol "refund" when an order is cancelled or refused
 *   (D-17), or when staff record a return refund (partial).
 * Both run only for orders whose shopper accepted cookies (D-18): the browser
 * reports the purchase only after consent, and that report is what starts them.
 * Calls never block checkout or admin actions and never log secrets or raw PII.
 */
class ServerTracking
{
    /** Browser ids the storefront may forward (first-party cookies, no personal data). */
    public const ID_PATTERNS = [
        'ga_client_id' => '/^\d{1,20}\.\d{1,20}$/',
        'fbp' => '/^fb\.\d\.\d{10,13}\.\d{1,25}$/',
        'fbc' => '/^fb\.\d\.\d{10,13}\.[A-Za-z0-9_\-]{1,500}$/',
    ];

    /**
     * The browser sent `purchase` (after consent). Keep its ids and send the
     * server-side Purchase once.
     *
     * @param  array<string, string|null>  $ids
     */
    public function purchaseReported(Order $order, array $ids, ?string $ip, ?string $userAgent): void
    {
        $clean = [];
        foreach (self::ID_PATTERNS as $key => $pattern) {
            $value = $ids[$key] ?? null;
            if (is_string($value) && preg_match($pattern, $value) === 1) {
                $clean[$key] = $value;
            }
        }
        if ($ip !== null) {
            $clean['ip'] = $ip;
        }
        if ($userAgent !== null && $userAgent !== '') {
            $clean['user_agent'] = mb_substr($userAgent, 0, 300);
        }
        $updated = Order::query()->whereKey($order->id)->whereNull('purchase_tracked_at')
            ->update(['purchase_tracked_at' => now(), 'tracking_ids' => $clean === [] ? null : json_encode($clean)]);
        if ($updated === 1 && $this->meta() !== null) {
            self::queue(new SendMetaPurchase($order->id));
        }
    }

    /** Cancelled or refused after the purchase was reported: full refund in GA4 (D-17). */
    public function orderVoided(Order $order): void
    {
        if ($order->purchase_tracked_at === null || $order->refund_tracked_at !== null || $this->ga4() === null) {
            return;
        }
        $order->refund_tracked_at = now();
        $order->saveQuietly();
        self::queue(new SendGa4Refund($order->id, null));
    }

    /** Staff recorded a return refund: partial refund in GA4. */
    public function refundRecorded(Order $order, int $amount): void
    {
        if ($order->purchase_tracked_at === null || $this->ga4() === null) {
            return;
        }
        self::queue(new SendGa4Refund($order->id, $amount));
    }

    /** @return array{pixel_id: string, token: string, test_code: string|null}|null */
    public function meta(): ?array
    {
        $i = $this->active('facebook_pixel');
        $pixel = $i?->setting('pixel_id');
        $token = $i?->credential('access_token');
        if ($pixel === null || $pixel === '' || $token === null || $token === '') {
            return null;
        }
        $test = $i->setting('test_event_code');

        return ['pixel_id' => $pixel, 'token' => $token, 'test_code' => $test === '' ? null : $test];
    }

    /** @return array{measurement_id: string, api_secret: string}|null */
    public function ga4(): ?array
    {
        $i = $this->active('google_analytics');
        $id = $i?->setting('measurement_id');
        $secret = $i?->credential('api_secret');

        return $id === null || $id === '' || $secret === null || $secret === '' ? null : ['measurement_id' => $id, 'api_secret' => $secret];
    }

    /** Called by the job; throws so the queue retries. */
    public function sendMetaPurchase(Order $order): void
    {
        $meta = $this->meta();
        if ($meta === null || $order->capi_purchase_sent_at !== null) {
            return;
        }
        // Token in the body, not the URL, so it never shows up in error messages or proxy logs.
        $body = ['data' => [self::metaPurchaseEvent($order)], 'access_token' => $meta['token']];
        if ($meta['test_code'] !== null) {
            $body['test_event_code'] = $meta['test_code'];
        }
        $version = (string) config('services.meta.graph_version', 'v26.0');
        $response = self::post("https://graph.facebook.com/{$version}/{$meta['pixel_id']}/events", $body, 'facebook_pixel', $order);
        $ok = $response->successful();
        IntegrationService::log('facebook_pixel', 'capi_purchase', $ok, $ok ? null : 'HTTP '.$response->status(), ['order' => $order->reference]);
        if (! $ok) {
            throw new \RuntimeException("Conversions API returned HTTP {$response->status()} for {$order->reference}.");
        }
        $order->forceFill(['capi_purchase_sent_at' => now()])->saveQuietly();
    }

    /** Called by the job; $amount null = the whole order. */
    public function sendGa4Refund(Order $order, ?int $amount): void
    {
        $ga4 = $this->ga4();
        $clientId = $order->tracking_ids['ga_client_id'] ?? null;
        if ($ga4 === null || $clientId === null) {
            IntegrationService::log('google_analytics', 'refund', false, 'Skipped: no GA client id for this order.', ['order' => $order->reference]);

            return;
        }
        $response = self::post(
            'https://www.google-analytics.com/mp/collect?measurement_id='.urlencode($ga4['measurement_id']).'&api_secret='.urlencode($ga4['api_secret']),
            ['client_id' => $clientId, 'events' => [self::ga4RefundEvent($order, $amount)]],
            'google_analytics', $order,
        );
        $ok = $response->successful();
        IntegrationService::log('google_analytics', 'refund', $ok, $ok ? null : 'HTTP '.$response->status(), ['order' => $order->reference, 'amount' => $amount]);
        if (! $ok) {
            throw new \RuntimeException("GA4 Measurement Protocol returned HTTP {$response->status()} for {$order->reference}.");
        }
    }

    /** @return array<string, mixed> */
    public static function metaPurchaseEvent(Order $order): array
    {
        $order->loadMissing('items');
        $ids = $order->tracking_ids ?? [];
        $user = array_filter([
            'ph' => [self::hash(self::metaPhone($order->customer_phone))],
            'em' => $order->customer_email ? [self::hash(mb_strtolower(trim($order->customer_email)))] : null,
            'external_id' => $order->user_id ? [self::hash('u'.$order->user_id)] : null,
            'client_ip_address' => $ids['ip'] ?? null,
            'client_user_agent' => $ids['user_agent'] ?? null,
            'fbp' => $ids['fbp'] ?? null,
            'fbc' => $ids['fbc'] ?? null,
        ], fn ($v) => $v !== null);

        return [
            'event_name' => 'Purchase',
            'event_time' => $order->placed_at->getTimestamp(),
            'event_id' => $order->reference, // same as the browser Pixel eventID
            'action_source' => 'website',
            'event_source_url' => config('store.storefront_url').'/order/'.$order->reference.'/',
            'user_data' => $user,
            'custom_data' => [
                'currency' => $order->currency,
                'value' => (float) Money::toDecimal($order->grand_total_amount),
                'content_type' => 'product',
                'content_ids' => $order->items->pluck('sku')->values()->all(),
                'contents' => $order->items->map(fn (OrderItem $i) => [
                    'id' => $i->sku, 'quantity' => $i->quantity, 'item_price' => (float) Money::toDecimal($i->unit_price_amount),
                ])->values()->all(),
                'num_items' => (int) $order->items->sum('quantity'),
                'order_id' => $order->reference,
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function ga4RefundEvent(Order $order, ?int $amount): array
    {
        return ['name' => 'refund', 'params' => [
            'currency' => $order->currency,
            'transaction_id' => $order->reference,
            'value' => (float) Money::toDecimal($amount ?? $order->grand_total_amount),
        ]];
    }

    /** SHA-256 of the normalised value, as Meta requires. */
    public static function hash(string $value): string
    {
        return hash('sha256', $value);
    }

    /** E.164 without "+" (Meta wants country code + digits). */
    public static function metaPhone(string $e164): string
    {
        return preg_replace('/\D/', '', $e164) ?? '';
    }

    /** @param  array<string, mixed>  $body */
    private static function post(string $url, array $body, string $provider, Order $order): Response
    {
        try {
            return Http::timeout(10)->asJson()->post($url, $body);
        } catch (ConnectionException) {
            // The original message holds the URL (GA4's api_secret is a query parameter).
            IntegrationService::log($provider, 'connection', false, 'Could not connect.', ['order' => $order->reference]);
            throw new \RuntimeException("Could not reach {$provider} for {$order->reference}.");
        }
    }

    private function active(string $provider): ?Integration
    {
        return Integration::query()->where('provider', $provider)->where('is_active', true)->first();
    }

    /**
     * After the transaction commits. Without a queue worker (cPanel sync
     * driver) the call runs after the response is sent, so nobody waits on it.
     */
    private static function queue(object $job): void
    {
        DB::afterCommit(function () use ($job) {
            if (config('queue.default') === 'sync') {
                dispatch($job)->afterResponse();
            } else {
                dispatch($job);
            }
        });
    }
}
