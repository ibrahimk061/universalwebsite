<?php

namespace App\Domain\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Delivery address snapshot for one order.
 *
 * @property int $order_id
 * @property string $recipient_name
 * @property string $phone
 * @property string $district
 * @property string|null $police_station
 * @property string $address_line
 * @property string|null $landmark
 */
class OrderAddress extends Model
{
    protected $primaryKey = 'order_id';

    public $incrementing = false;

    protected $guarded = [];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
