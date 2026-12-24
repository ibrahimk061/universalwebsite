<?php

namespace App\Domain\Orders\Models;

use App\Domain\Shipping\Couriers\CourierEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property string $courier
 * @property string|null $tracking_number
 * @property string $status
 * @property int|null $cod_collected_amount
 * @property int|null $created_by
 * @property Carbon|null $shipped_at
 * @property Carbon|null $delivered_at
 * @property string|null $consignment_id Set when booked through a courier API
 * @property string|null $courier_status The courier's own status (e.g. in_review, delivered)
 * @property Carbon|null $courier_status_at
 * @property int|null $courier_charge_amount
 */
class Shipment extends Model
{
    /** Couriers staff can pick when recording a shipment by hand (D-5). */
    public const COURIERS = ['steadfast' => 'Steadfast', 'pathao' => 'Pathao', 'carrybee' => 'Carrybee', 'custom' => 'Other / own delivery'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'shipped_at' => 'datetime', 'delivered_at' => 'datetime', 'courier_status_at' => 'datetime',
            'cod_collected_amount' => 'integer', 'courier_charge_amount' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function courierEvents(): HasMany
    {
        return $this->hasMany(CourierEvent::class);
    }

    public function courierLabel(): string
    {
        return self::COURIERS[$this->courier] ?? $this->courier;
    }
}
