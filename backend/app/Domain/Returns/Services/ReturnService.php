<?php

namespace App\Domain\Returns\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Integrations\Services\ServerTracking;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Returns\Enums\ReturnReason;
use App\Domain\Returns\Enums\ReturnStatus;
use App\Domain\Returns\Exceptions\ReturnRuleViolation;
use App\Domain\Returns\Models\ReturnRequest;
use App\Domain\Returns\Models\ReturnRequestPhoto;
use App\Models\User;
use App\Support\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Returns and refunds (D-9, owner 2026-12-21):
 * - the customer asks within 7 days of delivery, from the order page,
 *   with a reason and at least one photo; staff approve or reject;
 * - products marked "Not returnable" can't be returned;
 * - refunds for COD orders are paid by bKash / Nagad / bank (or cash) and
 *   recorded by staff with a reference; the shop never moves money here;
 * - the delivery charge is refunded only for a wrong or damaged item,
 *   and only once per order.
 * A refund can't exceed what the customer paid for the returned items
 * (after their coupon share, with VAT). Nothing here changes stock status.
 */
final class ReturnService
{
    public function __construct(private readonly ServerTracking $tracking) {}

    public const WINDOW_DAYS = 7;

    public const MAX_PHOTOS = 3;

    public function windowEndsAt(Order $order): ?CarbonInterface
    {
        return $order->delivered_at?->copy()->addDays(self::WINDOW_DAYS);
    }

    public function canRequest(Order $order, ?CarbonInterface $at = null): bool
    {
        $ends = $this->windowEndsAt($order);

        return $order->status === OrderStatus::Delivered && $ends !== null && ($at ?? now())->lt($ends)
            && array_sum($this->returnableQuantities($order)) > 0;
    }

    /**
     * How many of each order item can still be returned: not marked
     * "Not returnable", minus quantities in requests that weren't rejected.
     *
     * @return array<int, int> order item id => quantity
     */
    public function returnableQuantities(Order $order): array
    {
        $order->loadMissing('items');
        $productIds = $order->items->pluck('product_id')->filter()->unique()->all();
        $notReturnable = Product::query()->whereKey($productIds)->where('is_returnable', false)->pluck('id')->flip();
        $requested = DB::table('return_request_items')
            ->join('return_requests', 'return_requests.id', '=', 'return_request_items.return_request_id')
            ->where('return_requests.order_id', $order->id)
            ->where('return_requests.status', '!=', ReturnStatus::Rejected->value)
            ->groupBy('order_item_id')
            ->pluck(DB::raw('SUM(quantity)'), 'order_item_id');

        $out = [];
        foreach ($order->items as $item) {
            /** @var OrderItem $item */
            $out[$item->id] = $item->product_id !== null && $notReturnable->has($item->product_id)
                ? 0
                : max(0, $item->quantity - (int) ($requested[$item->id] ?? 0));
        }

        return $out;
    }

    /** What the customer paid for $quantity of this item: its line after the coupon share, plus VAT. */
    public static function paidFor(OrderItem $item, int $quantity): int
    {
        $paid = $item->line_total_amount - $item->discount_amount + $item->vat_amount;

        return intdiv($paid * $quantity, max(1, $item->quantity));
    }

    /**
     * @param  array<int|string, mixed>  $items  list of {order_item_id, quantity}
     * @param  list<UploadedFile>  $photos  already validated as images by the request
     */
    public function request(Order $order, ?User $customer, array $items, string $reason, ?string $details, array $photos): ReturnRequest
    {
        $reasonEnum = ReturnReason::tryFrom($reason) ?? throw new ReturnRuleViolation('Choose a reason.', 'reason');
        $details = $details !== null ? trim(strip_tags($details)) : null;
        if ($details !== null && mb_strlen($details) > 1000) {
            throw new ReturnRuleViolation('Use up to 1000 characters.', 'details');
        }
        if ($photos === [] || count($photos) > self::MAX_PHOTOS) {
            throw new ReturnRuleViolation('Add 1 to '.self::MAX_PHOTOS.' photos of the item.', 'photos');
        }

        return DB::transaction(function () use ($order, $customer, $items, $reasonEnum, $details, $photos) {
            // One request at a time per order, so quantities can't be claimed twice.
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (! $this->canRequest($order)) {
                throw new ReturnRuleViolation($order->status === OrderStatus::Delivered
                    ? 'The return window for this order has closed, or nothing in it can be returned.'
                    : 'Returns can be requested after the order is delivered.', 'items');
            }
            $left = $this->returnableQuantities($order);
            $byId = $order->items->keyBy('id');
            $lines = [];
            foreach ($items as $i => $row) {
                $id = (int) ($row['order_item_id'] ?? 0);
                $qty = (int) ($row['quantity'] ?? 0);
                if ($qty === 0) {
                    continue;
                }
                if (! $byId->has($id) || $qty < 0 || $qty > ($left[$id] ?? 0) || isset($lines[$id])) {
                    throw new ReturnRuleViolation('Choose items and quantities from this order that can still be returned.', "items.{$i}");
                }
                $lines[$id] = $qty;
            }
            if ($lines === []) {
                throw new ReturnRuleViolation('Choose at least one item to return.', 'items');
            }

            $return = new ReturnRequest;
            $return->forceFill([
                'reference' => $this->reference($order),
                'order_id' => $order->id,
                'user_id' => $customer?->id,
                'status' => ReturnStatus::Requested,
                'reason' => $reasonEnum,
                'details' => $details === '' ? null : $details,
                'items_amount' => 0,
                'delivery_refundable' => $reasonEnum->refundsDelivery(),
            ])->save();
            $total = 0;
            foreach ($lines as $id => $qty) {
                $amount = self::paidFor($byId[$id], $qty);
                $total += $amount;
                $return->items()->create(['order_item_id' => $id, 'quantity' => $qty, 'amount' => $amount]);
            }
            $return->forceFill(['items_amount' => $total])->save();

            foreach ($photos as $photo) {
                $ext = match ($photo->getMimeType()) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg',
                };
                $path = $photo->storeAs("returns/{$return->id}", Str::random(32).'.'.$ext, ReturnRequestPhoto::DISK);
                $return->photos()->create(['path' => $path, 'mime' => (string) $photo->getMimeType(), 'size' => (int) $photo->getSize()]);
            }

            activity('orders')->performedOn($order)->causedBy($customer)->event('return_requested')
                ->withProperties(['return' => $return->reference, 'items' => $lines, 'reason' => $reasonEnum->value])
                ->log("Return {$return->reference} requested");

            return $return;
        });
    }

    public function approve(ReturnRequest $return, User $actor, ?string $note = null): ReturnRequest
    {
        $this->authorize($actor, Permission::OrdersManage);

        return $this->decide($return, $actor, function (ReturnRequest $r) use ($note) {
            if ($r->status !== ReturnStatus::Requested) {
                throw new ReturnRuleViolation('Only requests waiting for review can be approved.', 'status');
            }
            $r->status = ReturnStatus::Approved;
            $r->staff_note = $this->note($note, 'staff_note');
        }, 'approved');
    }

    public function reject(ReturnRequest $return, User $actor, string $reason): ReturnRequest
    {
        $this->authorize($actor, Permission::OrdersManage);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw new ReturnRuleViolation('Tell the customer why (up to 500 characters).', 'rejection_reason');
        }

        return $this->decide($return, $actor, function (ReturnRequest $r) use ($reason) {
            if ($r->status !== ReturnStatus::Requested) {
                throw new ReturnRuleViolation('Only requests waiting for review can be rejected.', 'status');
            }
            $r->status = ReturnStatus::Rejected;
            $r->rejection_reason = $reason;
        }, 'rejected');
    }

    /** Largest refund for this request: its items, plus the delivery charge if it qualifies and wasn't refunded before. */
    public function maxRefund(ReturnRequest $return): int
    {
        $order = $return->order;
        if (! $return->delivery_refundable) {
            return $return->items_amount;
        }
        $deliveryRefunded = ReturnRequest::query()->where('order_id', $order->id)->whereKeyNot($return->id)
            ->where('status', ReturnStatus::Refunded->value)->get()
            ->sum(fn (ReturnRequest $r) => max(0, (int) $r->refund_amount - $r->items_amount));

        return $return->items_amount + max(0, $order->shipping_amount - $deliveryRefunded);
    }

    /** Staff record a refund they already paid outside the shop (bKash / Nagad / bank / cash). */
    public function recordRefund(ReturnRequest $return, User $actor, string|int $amount, string $method, string $reference): ReturnRequest
    {
        $this->authorize($actor, Permission::OrdersRefund);
        try {
            $paisa = Money::parse($amount);
        } catch (\InvalidArgumentException) {
            throw new ReturnRuleViolation('Enter an amount like 550 or 99.50.', 'refund_amount');
        }
        if (! array_key_exists($method, ReturnRequest::REFUND_METHODS)) {
            throw new ReturnRuleViolation('Choose how the refund was paid.', 'refund_method');
        }
        $reference = trim($reference);
        if ($reference === '' || mb_strlen($reference) > 100) {
            throw new ReturnRuleViolation('Enter the transaction ID or reference (up to 100 characters).', 'refund_reference');
        }

        return $this->decide($return, $actor, function (ReturnRequest $r) use ($paisa, $method, $reference, $actor) {
            if ($r->status !== ReturnStatus::Approved) {
                throw new ReturnRuleViolation('Approve the return before recording its refund.', 'status');
            }
            $max = $this->maxRefund($r);
            if ($paisa < 1 || $paisa > $max) {
                throw new ReturnRuleViolation('The refund must be between ৳0.01 and '.Money::format($max).'.', 'refund_amount');
            }
            $r->forceFill([
                'status' => ReturnStatus::Refunded,
                'refund_amount' => $paisa,
                'refund_method' => $method,
                'refund_reference' => $reference,
                'refunded_by' => $actor->id,
                'refunded_at' => now(),
            ]);

            $order = $r->order;
            $refunded = (int) ReturnRequest::query()->where('order_id', $order->id)->whereKeyNot($r->id)
                ->where('status', ReturnStatus::Refunded->value)->sum('refund_amount') + $paisa;
            $to = $refunded >= $order->grand_total_amount ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded;
            if ($order->payment_status !== $to) {
                $order->statusHistory()->create([
                    'field' => 'payment_status', 'from' => $order->payment_status->value, 'to' => $to->value,
                    'actor_id' => $actor->id, 'note' => 'Refund '.Money::format($paisa).' for '.$r->reference,
                ]);
                $order->payment_status = $to;
                $order->save();
            }
            $this->tracking->refundRecorded($order, $paisa); // GA4 partial refund after commit
        }, 'refunded');
    }

    /** @param  callable(ReturnRequest): void  $change */
    private function decide(ReturnRequest $return, User $actor, callable $change, string $event): ReturnRequest
    {
        return DB::transaction(function () use ($return, $actor, $change, $event) {
            Order::query()->whereKey($return->order_id)->lockForUpdate()->first();
            $fresh = ReturnRequest::query()->whereKey($return->id)->lockForUpdate()->firstOrFail();
            $before = $fresh->status->value;
            $change($fresh);
            if ($event !== 'refunded') {
                $fresh->decided_by = $actor->id;
                $fresh->decided_at = now();
            }
            $fresh->save();
            activity('orders')->performedOn($fresh->order)->causedBy($actor)->event("return_{$event}")
                ->withProperties(['return' => $fresh->reference, 'from' => $before, 'to' => $fresh->status->value,
                    'refund_amount' => $fresh->refund_amount, 'refund_method' => $fresh->refund_method])
                ->log("Return {$fresh->reference} {$event}");
            $return->setRawAttributes($fresh->getAttributes(), true);

            return $fresh;
        });
    }

    private function note(?string $note, string $field): ?string
    {
        $note = $note !== null ? trim($note) : null;
        if ($note !== null && mb_strlen($note) > 1000) {
            throw new ReturnRuleViolation('Use up to 1000 characters.', $field);
        }

        return $note === '' ? null : $note;
    }

    private function reference(Order $order): string
    {
        $n = ReturnRequest::query()->where('order_id', $order->id)->count() + 1;

        return $order->reference.'-R'.$n;
    }

    private function authorize(User $actor, Permission $permission): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can($permission->value)) {
            throw new AuthorizationException('You don’t have permission to do this.');
        }
    }
}
