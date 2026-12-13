<?php

namespace App\Domain\Shipping\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $shipping_method_id
 * @property int $shipping_class_id
 * @property int $cost paisa
 */
class ShippingMethodClassCost extends Model
{
    protected $fillable = ['shipping_class_id', 'cost'];

    protected function casts(): array
    {
        return ['cost' => 'integer'];
    }

    public function shippingClass(): BelongsTo
    {
        return $this->belongsTo(ShippingClass::class);
    }
}
