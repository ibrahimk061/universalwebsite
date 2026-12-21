<?php

namespace App\Domain\Returns\Models;

use App\Domain\Orders\Models\OrderItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $return_request_id
 * @property int $order_item_id
 * @property int $quantity
 * @property int $amount paisa paid for this quantity (after discount, with VAT)
 */
class ReturnRequestItem extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }
}
