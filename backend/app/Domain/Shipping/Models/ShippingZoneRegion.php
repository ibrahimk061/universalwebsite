<?php

namespace App\Domain\Shipping\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $shipping_zone_id
 * @property string $district
 * @property string $police_station '' = whole district
 */
class ShippingZoneRegion extends Model
{
    protected $fillable = ['district', 'police_station'];

    protected $attributes = ['police_station' => ''];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }
}
