<?php

namespace App\Domain\Returns\Models;

use App\Domain\Orders\Models\Order;
use App\Domain\Returns\Enums\ReturnReason;
use App\Domain\Returns\Enums\ReturnStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A customer's return request for items of one delivered order (D-9).
 *
 * @property int $id
 * @property string $reference
 * @property int $order_id
 * @property int|null $user_id
 * @property ReturnStatus $status
 * @property ReturnReason $reason
 * @property string|null $details
 * @property int $items_amount
 * @property bool $delivery_refundable
 * @property string|null $staff_note
 * @property string|null $rejection_reason
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property int|null $refund_amount
 * @property string|null $refund_method
 * @property string|null $refund_reference
 * @property int|null $refunded_by
 * @property Carbon|null $refunded_at
 * @property Carbon $created_at
 */
class ReturnRequest extends Model
{
    public const REFUND_METHODS = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'bank' => 'Bank transfer', 'cash' => 'Cash'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => ReturnStatus::class,
            'reason' => ReturnReason::class,
            'items_amount' => 'integer',
            'delivery_refundable' => 'boolean',
            'decided_at' => 'datetime',
            'refund_amount' => 'integer',
            'refunded_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'reference';
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<ReturnRequestItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ReturnRequestItem::class);
    }

    /** @return HasMany<ReturnRequestPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(ReturnRequestPhoto::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
