<?php

namespace App\Domain\Shipping\Couriers;

use App\Domain\Orders\Models\Shipment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One status update from a courier (webhook, refresh or booking). */
class CourierEvent extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['event_at' => 'datetime', 'cod_amount' => 'integer', 'delivery_charge' => 'integer'];
    }

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class);
    }
}
