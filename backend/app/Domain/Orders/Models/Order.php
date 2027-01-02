<?php

namespace App\Domain\Orders\Models;

use App\Domain\Orders\Enums\FulfilmentStatus;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Enums\PaymentStatus;
use App\Domain\Payments\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A placed order. Amounts are paisa and frozen at placement.
 *
 * @property int $id
 * @property string $reference
 * @property string $access_token_hash
 * @property int|null $user_id
 * @property string $customer_name
 * @property string $customer_phone
 * @property string|null $customer_email
 * @property OrderStatus $status
 * @property PaymentStatus $payment_status
 * @property FulfilmentStatus $fulfilment_status
 * @property string $payment_method cod|bkash|nagad
 * @property string $payment_plan cod|advance|full (owner, 2027-01-02)
 * @property int $paid_amount paisa received so far (online payments + cash collected)
 * @property string $currency
 * @property int $subtotal_amount
 * @property int $discount_amount
 * @property Carbon|null $delivered_at starts the 7-day return window (D-9)
 * @property string|null $coupon_code snapshot of the applied coupon (D-7)
 * @property int $vat_amount
 * @property int $shipping_amount
 * @property int $grand_total_amount
 * @property int|null $shipping_method_id
 * @property string $shipping_method_title
 * @property string|null $shipping_zone_name
 * @property string|null $customer_note
 * @property string|null $staff_note
 * @property Carbon $placed_at
 * @property Carbon|null $confirmed_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $purchase_tracked_at
 * @property array<string, string>|null $tracking_ids browser ids + IP/UA, only for shoppers who accepted cookies
 * @property Carbon|null $capi_purchase_sent_at
 * @property Carbon|null $refund_tracked_at
 */
class Order extends Model
{
    /** Statuses that still count as "open" for the per-phone COD limit (D-4). */
    public const OPEN_STATUSES = ['pending', 'confirmed', 'on_hold', 'processing', 'packed', 'shipped'];

    protected $guarded = ['id'];

    protected $hidden = ['access_token_hash', 'ip_address', 'user_agent'];

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'fulfilment_status' => FulfilmentStatus::class,
            'subtotal_amount' => 'integer',
            'discount_amount' => 'integer',
            'vat_amount' => 'integer',
            'shipping_amount' => 'integer',
            'grand_total_amount' => 'integer',
            'paid_amount' => 'integer',
            'placed_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'purchase_tracked_at' => 'datetime',
            'tracking_ids' => 'array',
            'capi_purchase_sent_at' => 'datetime',
            'refund_tracked_at' => 'datetime',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function address(): HasOne
    {
        return $this->hasOne(OrderAddress::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)->orderBy('id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(Shipment::class)->orderBy('id');
    }

    public function latestShipment(): HasOne
    {
        return $this->hasOne(Shipment::class)->latestOfMany();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /** What is still owed: collected by the courier on delivery. */
    public function amountDue(): int
    {
        return max(0, $this->grand_total_amount - $this->paid_amount);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function tokenMatches(?string $token): bool
    {
        return is_string($token) && $token !== '' && strlen($token) <= 128
            && hash_equals($this->access_token_hash, self::hashToken($token));
    }
}
