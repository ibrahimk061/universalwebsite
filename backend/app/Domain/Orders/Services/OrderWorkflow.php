<?php

namespace App\Domain\Orders\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Services\ServerTracking;
use App\Domain\Notifications\Services\OrderEmailNotifier;
use App\Domain\Notifications\Services\OrderSmsNotifier;
use App\Domain\Orders\Enums\FulfilmentStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\Shipment;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Order state machine (docs/ARCHITECTURE.md §6, D-8). Every change is
 * written to order_status_histories with the actor. No transition changes
 * stock status (D-1/D-2).
 *
 * Cancelling (D-8): the customer only while pending; Order & Support staff
 * while pending or on hold; after confirmation and before shipping only
 * holders of orders.cancel_after_confirm (Manager, Owner).
 *
 * Returns after delivery and refunds: Domain/Returns (D-9).
 */
final class OrderWorkflow
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'pending' => ['confirmed', 'on_hold', 'cancelled'],
        'on_hold' => ['confirmed', 'cancelled'],
        'confirmed' => ['processing', 'on_hold', 'cancelled'],
        'processing' => ['packed', 'cancelled'],
        'packed' => ['shipped', 'cancelled'],
        'shipped' => ['delivered', 'returned'],
        'delivered' => [],
        'returned' => [],
        'refunded' => [],
        'cancelled' => [],
        'failed' => [],
    ];

    /** Statuses from which a cancel needs orders.cancel_after_confirm. */
    private const CANCEL_NEEDS_SENIOR = ['confirmed', 'processing', 'packed'];

    /**
     * @return list<OrderStatus>
     */
    public static function nextStatuses(Order $order): array
    {
        return array_map(fn (string $s) => OrderStatus::from($s), self::TRANSITIONS[$order->status->value] ?? []);
    }

    public function __construct(private readonly ServerTracking $tracking) {}

    public function canCancel(Order $order, User $actor): bool
    {
        return in_array('cancelled', self::TRANSITIONS[$order->status->value] ?? [], true)
            && $this->isStaff($actor, Permission::OrdersManage)
            && (! in_array($order->status->value, self::CANCEL_NEEDS_SENIOR, true) || $actor->can(Permission::OrdersCancelAfterConfirm->value));
    }

    /**
     * Staff status change. Shipping goes through ship(), cancelling through cancel().
     */
    public function transition(Order $order, OrderStatus $to, User $actor, ?string $note = null): Order
    {
        if ($to === OrderStatus::Cancelled) {
            return $this->cancel($order, $actor, (string) $note);
        }
        if ($to === OrderStatus::Shipped) {
            throw new OrderRuleViolation('Use "Mark shipped" to record the courier and tracking number.', 'status');
        }
        $this->authorize($actor, Permission::OrdersManage);

        return $this->locked($order, function (Order $order) use ($to, $actor, $note) {
            $this->assertAllowed($order, $to);
            $this->apply($order, $to, $actor, $note);

            return $order;
        });
    }

    public function cancel(Order $order, User $actor, string $reason): Order
    {
        $this->authorize($actor, Permission::OrdersManage);
        $reason = trim($reason);
        if ($reason === '') {
            throw new OrderRuleViolation('Give a reason for cancelling.', 'reason');
        }

        return $this->locked($order, function (Order $order) use ($actor, $reason) {
            $this->assertAllowed($order, OrderStatus::Cancelled);
            if (in_array($order->status->value, self::CANCEL_NEEDS_SENIOR, true) && ! $actor->can(Permission::OrdersCancelAfterConfirm->value)) {
                throw new AuthorizationException('Only a Manager or Owner can cancel an order after it is confirmed.');
            }
            $this->applyCancel($order, $actor, $reason);

            return $order;
        });
    }

    /** Customer self-service cancel (D-8): only while pending. */
    public function cancelByCustomer(Order $order, ?string $reason): Order
    {
        return $this->locked($order, function (Order $order) use ($reason) {
            if ($order->status !== OrderStatus::Pending) {
                throw new OrderRuleViolation('This order can no longer be cancelled online. Please contact us.', 'status');
            }
            $reason = trim((string) $reason);
            $this->applyCancel($order, null, 'Cancelled by customer'.($reason !== '' ? ': '.$reason : ''));

            return $order;
        });
    }

    public function ship(Order $order, User $actor, string $courier, string $trackingNumber, ?string $note = null): Order
    {
        $this->authorize($actor, Permission::OrdersManage);
        if (! array_key_exists($courier, Shipment::COURIERS)) {
            throw new OrderRuleViolation('Choose a courier from the list.', 'courier');
        }
        $trackingNumber = trim($trackingNumber);
        if ($trackingNumber === '' || mb_strlen($trackingNumber) > 100) {
            throw new OrderRuleViolation('Enter the tracking or consignment number (up to 100 characters).', 'tracking_number');
        }

        return $this->locked($order, function (Order $order) use ($actor, $courier, $trackingNumber, $note) {
            $this->assertAllowed($order, OrderStatus::Shipped);
            $order->shipments()->create([
                'courier' => $courier, 'tracking_number' => $trackingNumber, 'status' => 'shipped',
                'created_by' => $actor->id, 'shipped_at' => now(),
            ]);
            $this->apply($order, OrderStatus::Shipped, $actor, $note ?? Shipment::COURIERS[$courier].' '.$trackingNumber);

            return $order;
        });
    }

    /**
     * The courier reported the parcel delivered (webhook or status refresh).
     * No staff actor: the history row says which courier said so.
     */
    public function markDeliveredByCourier(Order $order, string $note): Order
    {
        return $this->locked($order, function (Order $order) use ($note) {
            if ($order->status !== OrderStatus::Shipped) {
                return $order; // already moved on (delivered, returned) — never go backwards
            }
            $this->apply($order, OrderStatus::Delivered, null, $note);

            return $order;
        });
    }

    /**
     * Cash collected for a COD order. Only the full order total can be
     * recorded; partial collection is part of the return policy (D-9).
     */
    public function markCodCollected(Order $order, User $actor): Order
    {
        $this->authorize($actor, Permission::OrdersManage);

        return $this->locked($order, function (Order $order) use ($actor) {
            if ($order->payment_method !== 'cod') {
                throw new OrderRuleViolation('Only cash-on-delivery orders can be marked as collected.', 'payment_status');
            }
            if ($order->payment_status !== PaymentStatus::Unpaid) {
                throw new OrderRuleViolation('Payment is already recorded for this order.', 'payment_status');
            }
            if (! in_array($order->status, [OrderStatus::Shipped, OrderStatus::Delivered], true)) {
                throw new OrderRuleViolation('Cash can only be recorded once the order is shipped or delivered.', 'payment_status');
            }
            $this->history($order, 'payment_status', $order->payment_status->value, PaymentStatus::Paid->value, $actor, 'COD collected');
            $order->payment_status = PaymentStatus::Paid;
            $order->save();
            $order->latestShipment?->forceFill(['cod_collected_amount' => $order->grand_total_amount])->save();

            return $order;
        });
    }

    public function updateStaffNote(Order $order, User $actor, ?string $note): Order
    {
        $this->authorize($actor, Permission::OrdersManage);
        $note = $note !== null ? trim($note) : null;
        if ($note !== null && mb_strlen($note) > 2000) {
            throw new OrderRuleViolation('Staff notes can be up to 2000 characters.', 'staff_note');
        }
        $order->staff_note = $note === '' ? null : $note;
        $order->save();

        return $order;
    }

    private function assertAllowed(Order $order, OrderStatus $to): void
    {
        if (! in_array($to->value, self::TRANSITIONS[$order->status->value] ?? [], true)) {
            throw new OrderRuleViolation("An order cannot move from {$order->status->label()} to {$to->label()}.", 'status');
        }
    }

    private function apply(Order $order, OrderStatus $to, ?User $actor, ?string $note): void
    {
        $from = $order->status;
        $this->history($order, 'status', $from->value, $to->value, $actor, $note);
        $order->status = $to;
        if ($to === OrderStatus::Confirmed && $order->confirmed_at === null) {
            $order->confirmed_at = now();
        }
        if ($to === OrderStatus::Delivered) {
            $order->delivered_at = now(); // starts the return window (D-9)
        }
        $sms = match ($to) {
            OrderStatus::Confirmed => 'order_confirmed',
            OrderStatus::Shipped => 'order_shipped',
            OrderStatus::Delivered => 'order_delivered',
            default => null,
        };
        if ($sms !== null) {
            OrderSmsNotifier::queue($order, $sms);
            OrderEmailNotifier::queue($order, $sms);
        }

        $fulfilment = match ($to) {
            OrderStatus::Packed => FulfilmentStatus::Packed,
            OrderStatus::Shipped => FulfilmentStatus::Shipped,
            OrderStatus::Delivered => FulfilmentStatus::Delivered,
            OrderStatus::Returned => FulfilmentStatus::Returned,
            default => null,
        };
        if ($fulfilment !== null && $fulfilment !== $order->fulfilment_status) {
            $this->history($order, 'fulfilment_status', $order->fulfilment_status->value, $fulfilment->value, $actor, null);
            $order->fulfilment_status = $fulfilment;
        }
        if (in_array($to, [OrderStatus::Delivered, OrderStatus::Returned], true)) {
            $order->latestShipment?->forceFill([
                'status' => $to->value,
                'delivered_at' => $to === OrderStatus::Delivered ? now() : null,
            ])->save();
        }
        $order->save();
        if ($to === OrderStatus::Returned) {
            $this->tracking->orderVoided($order); // refused at the door: GA4 refund (D-17)
        }
    }

    private function applyCancel(Order $order, ?User $actor, string $reason): void
    {
        $this->history($order, 'status', $order->status->value, OrderStatus::Cancelled->value, $actor, $reason);
        $order->status = OrderStatus::Cancelled;
        $order->cancelled_at = now();
        $order->cancel_reason = mb_substr($reason, 0, 255);
        $order->save();
        $this->tracking->orderVoided($order); // GA4 refund after commit (D-17)
    }

    private function history(Order $order, string $field, ?string $from, string $to, ?User $actor, ?string $note): void
    {
        $order->statusHistory()->create([
            'field' => $field, 'from' => $from, 'to' => $to,
            'actor_id' => $actor?->id, 'note' => $note !== null ? mb_substr($note, 0, 500) : null,
        ]);
    }

    /**
     * @param  callable(Order): Order  $callback
     */
    private function locked(Order $order, callable $callback): Order
    {
        return DB::transaction(function () use ($order, $callback) {
            $fresh = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $result = $callback($fresh);
            $order->setRawAttributes($fresh->getAttributes(), true);
            $order->unsetRelations();

            return $result;
        });
    }

    private function authorize(User $actor, Permission $permission): void
    {
        if (! $this->isStaff($actor, $permission)) {
            throw new AuthorizationException('You cannot change orders.');
        }
    }

    private function isStaff(User $actor, Permission $permission): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can($permission->value);
    }
}
