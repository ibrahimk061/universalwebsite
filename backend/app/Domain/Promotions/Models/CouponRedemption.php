<?php

namespace App\Domain\Promotions\Models;

use App\Domain\Orders\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One use of a coupon by an order. Cancelled orders don't count towards
 * the limits (the redemption stays for the record).
 *
 * @property int $coupon_id
 * @property int $order_id
 * @property int|null $user_id
 * @property string $phone E.164
 * @property int $discount_amount paisa
 */
class CouponRedemption extends Model
{
    protected $guarded = ['id'];

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
