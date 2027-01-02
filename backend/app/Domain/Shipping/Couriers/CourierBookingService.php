<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Models\Integration;
use App\Domain\Integrations\Services\IntegrationService;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\Shipment;
use App\Domain\Orders\Services\OrderWorkflow;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Books packed orders with a courier API and keeps the courier's status
 * (D-5, FlowTech model). Only couriers with an adapter can be booked;
 * others stay on "Mark shipped" with a typed tracking number.
 *
 * Money rule (same as FlowTech): the COD amount sent to the courier is the
 * order's grand total while it is unpaid, otherwise 0. Courier "delivered"
 * moves the order to Delivered; cancelled/returned/hold are only recorded,
 * because staff decide what happens to the order when the parcel is back.
 */
final class CourierBookingService
{
    public const MAX_BULK = 50;

    /** Couriers that have an API adapter. */
    public const BOOKABLE = ['steadfast' => SteadfastGateway::class, 'pathao' => PathaoGateway::class, 'carrybee' => CarrybeeGateway::class];

    /**
     * Courier statuses that mean the whole parcel reached the customer.
     * "partial_delivered" is NOT here: part of the order came back, which is
     * a refund/return decision for staff, so it is only recorded.
     */
    private const DELIVERED = ['delivered'];

    public function __construct(private readonly OrderWorkflow $workflow) {}

    public static function integration(string $courier): ?Integration
    {
        return array_key_exists($courier, self::BOOKABLE)
            ? Integration::query()->where('provider', $courier)->where('is_active', true)->first()
            : null;
    }

    /** @return array<string, string> courier key => label, only active ones */
    public static function available(): array
    {
        $out = [];
        foreach (array_keys(self::BOOKABLE) as $key) {
            if (self::integration($key) !== null) {
                $out[$key] = Shipment::COURIERS[$key];
            }
        }

        return $out;
    }

    public function gateway(string $courier): CourierGateway
    {
        $integration = self::integration($courier) ?? throw new CourierException('Turn on '.(Shipment::COURIERS[$courier] ?? $courier).' in Integrations first.');
        $class = self::BOOKABLE[$courier];

        return new $class($integration);
    }

    /**
     * Books each order on its own; one failure never blocks the rest.
     *
     * @param  Collection<int, Order>  $orders
     * @return array{booked: list<string>, failed: array<string, string>}
     */
    public function book(Collection $orders, string $courier, User $actor): array
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::OrdersManage->value)) {
            throw new AuthorizationException('You are not allowed to ship orders.');
        }
        if ($orders->count() > self::MAX_BULK) {
            throw new CourierException('Book at most '.self::MAX_BULK.' orders at a time.');
        }
        $gateway = $this->gateway($courier);
        $integration = self::integration($courier);
        $booked = [];
        $failed = [];

        foreach ($orders as $order) {
            try {
                $this->bookOne($order, $courier, $gateway, $actor);
                $booked[] = $order->reference;
                IntegrationService::log($integration, 'book_parcel', true, 'Booked '.$order->reference);
            } catch (CourierException|OrderRuleViolation $e) {
                $failed[$order->reference] = $e->getMessage();
                IntegrationService::log($integration, 'book_parcel', false, $order->reference.': '.$e->getMessage());
            }
        }

        return ['booked' => $booked, 'failed' => $failed];
    }

    private function bookOne(Order $order, string $courier, CourierGateway $gateway, User $actor): void
    {
        $order->loadMissing('address');
        if ($order->status !== OrderStatus::Packed) {
            throw new OrderRuleViolation('Only packed orders can be booked (now '.$order->status->label().').', 'status');
        }
        if ($order->shipments()->where('courier', $courier)->whereNotNull('consignment_id')->exists()) {
            throw new OrderRuleViolation('Already booked with '.Shipment::COURIERS[$courier].'.', 'status');
        }
        $address = $order->address ?? throw new OrderRuleViolation('The order has no delivery address.', 'address');
        $phone = self::localPhone($address->phone ?: $order->customer_phone)
            ?? throw new OrderRuleViolation('The phone number is not a valid Bangladeshi mobile number.', 'phone');

        $booking = $gateway->book(new CourierParcel(
            invoice: $order->reference,
            recipientName: $address->recipient_name ?: $order->customer_name,
            recipientPhone: $phone,
            recipientAddress: implode(', ', array_filter([$address->address_line, $address->landmark, $address->police_station, $address->district])),
            codAmount: $order->payment_status === PaymentStatus::Paid ? 0 : $order->amountDue(), // the rest after any online payment
            note: $order->customer_note,
            district: $address->district,
            policeStation: $address->police_station,
            itemQuantity: max(1, (int) $order->items()->sum('quantity')),
        ));

        try {
            $this->workflow->ship($order, $actor, $courier, $booking->trackingCode, 'Booked with '.Shipment::COURIERS[$courier].' (consignment '.$booking->consignmentId.')');
        } catch (OrderRuleViolation $e) {
            // The parcel exists at the courier but the order changed meanwhile: tell staff exactly what to fix.
            throw new CourierException("Booked at the courier (consignment {$booking->consignmentId}, tracking {$booking->trackingCode}) but the order could not be marked shipped: {$e->getMessage()}");
        }
        $shipment = $order->shipments()->latest('id')->firstOrFail();
        $shipment->forceFill([
            'consignment_id' => $booking->consignmentId,
            'courier_status' => $booking->status,
            'courier_status_at' => now(),
        ])->save();
        $this->record($shipment, $courier, 'booking', ['status' => $booking->status, 'invoice' => $order->reference]);
    }

    /** "Refresh status" from the admin: asks the courier and applies the answer. */
    public function refresh(Shipment $shipment, User $actor): string
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::OrdersView->value)) {
            throw new AuthorizationException('You are not allowed to view orders.');
        }
        if ($shipment->consignment_id === null) {
            throw new CourierException('This shipment was not booked through a courier API.');
        }
        $status = $this->gateway($shipment->courier)->status($shipment->consignment_id);
        $this->applyStatus($shipment, $status, 'refresh', []);

        return $status;
    }

    /**
     * A courier status update (webhook or refresh). Duplicates are ignored.
     *
     * @param  array{invoice?: ?string, message?: ?string, cod_amount?: ?int, delivery_charge?: ?int, event_at?: ?Carbon, notification_type?: ?string}  $extra
     */
    public function applyStatus(Shipment $shipment, string $status, string $source, array $extra): void
    {
        $status = mb_strtolower(trim($status));
        if ($source === 'refresh' && $status === $shipment->courier_status) {
            return; // nothing new
        }
        $at = $extra['event_at'] ?? now();
        // Courier time of the newest status already applied from a webhook.
        $newest = $shipment->courierEvents()->where('source', 'webhook')->whereNotNull('status')->max('event_at');
        if (! $this->record($shipment, $shipment->courier, $source, ['status' => $status] + $extra)) {
            return; // already processed
        }
        if ($source === 'webhook' && $newest !== null && $at->lt(Carbon::parse($newest))) {
            return; // an older update arriving late never overwrites a newer one
        }
        $shipment->forceFill([
            'courier_status' => mb_substr($status, 0, 40),
            'courier_status_at' => $at,
            'courier_charge_amount' => $extra['delivery_charge'] ?? $shipment->courier_charge_amount,
        ])->save();

        $order = $shipment->order;
        if (in_array($status, self::DELIVERED, true) && $order !== null && $order->status === OrderStatus::Shipped) {
            $this->workflow->markDeliveredByCourier($order, Shipment::COURIERS[$shipment->courier].' reported delivered');
        }
    }

    /**
     * A Steadfast webhook body (already authenticated by the controller).
     *
     * @param  array<string, mixed>  $p
     */
    public function handleSteadfastWebhook(array $p): void
    {
        $type = self::str($p['notification_type'] ?? null, 40);
        $this->handleWebhook('steadfast', self::str($p['consignment_id'] ?? null, 64), self::str($p['invoice'] ?? null, 40),
            $type === 'delivery_status' ? self::str($p['status'] ?? null, 40) : null, [
                'notification_type' => $type,
                'message' => self::str($p['tracking_message'] ?? null, 500),
                'cod_amount' => self::paisa($p['cod_amount'] ?? null),
                'delivery_charge' => self::paisa($p['delivery_charge'] ?? null),
                'event_at' => self::eventTime($p['updated_at'] ?? null),
            ]);
    }

    /**
     * A Pathao webhook body (already authenticated by the controller).
     * Every Pathao event is a status: "order.partial-delivery" → partial_delivery.
     *
     * @param  array<string, mixed>  $p
     */
    public function handlePathaoWebhook(array $p): void
    {
        $event = self::str($p['event'] ?? null, 40);
        $status = $event !== null && str_starts_with($event, 'order.') ? PathaoGateway::normalise(substr($event, 6)) : null;
        $this->handleWebhook('pathao', self::str($p['consignment_id'] ?? null, 64), self::str($p['merchant_order_id'] ?? null, 40), $status, [
            'notification_type' => $event,
            'message' => self::str($p['reason'] ?? null, 500),
            'cod_amount' => self::paisa($p['collected_amount'] ?? null),
            'delivery_charge' => self::paisa($p['delivery_fee'] ?? null),
            'event_at' => self::eventTime($p['updated_at'] ?? null),
        ]);
    }

    /**
     * A Carrybee webhook body (already authenticated by the controller).
     * Like Pathao, every event is a status ("order.delivery-on-hold").
     *
     * @param  array<string, mixed>  $p
     */
    public function handleCarrybeeWebhook(array $p): void
    {
        if (isset($p['data']) && is_array($p['data']) && ! isset($p['event'])) {
            $p = $p['data'];
        }
        $event = self::str($p['event'] ?? null, 40);
        $status = $event !== null ? PathaoGateway::normalise((string) preg_replace('/^order\./', '', $event)) : null;
        $reason = trim(implode(' · ', array_filter([self::str($p['reason'] ?? null, 250), self::str($p['remarks'] ?? null, 240)])));
        $this->handleWebhook('carrybee', self::str($p['consignment_id'] ?? null, 64), self::str($p['merchant_order_id'] ?? null, 40),
            in_array($status, ['created', 'updated'], true) ? null : $status, [
                'notification_type' => $event,
                'message' => $reason !== '' ? $reason : null,
                'cod_amount' => self::paisa($p['collected_amount'] ?? null),
                'delivery_charge' => self::paisa($p['delivery_fee'] ?? null),
                'event_at' => self::eventTime($p['timestamptz'] ?? $p['updated_at'] ?? null),
            ]);
    }

    /**
     * Matches the shipment by consignment id, then by our order reference,
     * and applies a status (null = tracking note only). Every event is
     * stored for audit, even when no shipment matches.
     *
     * @param  array<string, mixed>  $extra
     */
    private function handleWebhook(string $courier, ?string $cid, ?string $invoice, ?string $status, array $extra): void
    {
        $shipment = null;
        if ($cid !== null) {
            $shipment = Shipment::query()->where('courier', $courier)->where('consignment_id', $cid)->latest('id')->first();
        }
        if ($shipment === null && $invoice !== null) {
            $shipment = Shipment::query()->where('courier', $courier)->whereNotNull('consignment_id')
                ->whereHas('order', fn ($q) => $q->where('reference', $invoice))->latest('id')->first();
        }
        $extra = ['consignment_id' => $cid, 'invoice' => $invoice] + $extra;

        if ($shipment !== null && $status !== null) {
            $this->applyStatus($shipment, $status, 'webhook', $extra);

            return;
        }
        $this->record($shipment, $courier, 'webhook', ['status' => $status !== null ? mb_strtolower($status) : null] + $extra);
    }

    private static function str(mixed $v, int $max): ?string
    {
        return is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
    }

    private static function paisa(mixed $taka): ?int
    {
        return is_numeric($taka) && (float) $taka >= 0 ? (int) round(((float) $taka) * 100) : null;
    }

    /** Couriers send "Y-m-d H:i:s" in Bangladesh time (ISO strings with an offset also work). */
    private static function eventTime(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value, 'Asia/Dhaka')->utc();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $e
     * @return bool false when the same update was already stored
     */
    private function record(?Shipment $shipment, string $courier, string $source, array $e): bool
    {
        $fingerprint = hash('sha256', implode('|', [
            $courier, $shipment?->consignment_id ?? ($e['consignment_id'] ?? ''), $source, $e['notification_type'] ?? '',
            $e['status'] ?? '', $e['message'] ?? '', isset($e['event_at']) ? $e['event_at']->toIso8601String() : ($source === 'webhook' ? '' : (string) microtime(true)),
        ]));
        if (CourierEvent::query()->where('fingerprint', $fingerprint)->exists()) {
            return false;
        }
        CourierEvent::query()->create([
            'shipment_id' => $shipment?->id,
            'courier' => $courier,
            'source' => $source,
            'consignment_id' => $shipment?->consignment_id ?? ($e['consignment_id'] ?? null),
            'invoice' => isset($e['invoice']) ? mb_substr((string) $e['invoice'], 0, 40) : null,
            'notification_type' => isset($e['notification_type']) ? mb_substr((string) $e['notification_type'], 0, 40) : null,
            'status' => isset($e['status']) ? mb_substr((string) $e['status'], 0, 40) : null,
            'message' => isset($e['message']) ? mb_substr((string) $e['message'], 0, 500) : null,
            'cod_amount' => $e['cod_amount'] ?? null,
            'delivery_charge' => $e['delivery_charge'] ?? null,
            'fingerprint' => $fingerprint,
            'event_at' => $e['event_at'] ?? now(),
        ]);

        return true;
    }

    /** +8801XXXXXXXXX / 8801… / 01… → 01XXXXXXXXX, or null. */
    public static function localPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone) ?? '';
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) ? $digits : null;
    }
}
