<?php

namespace App\Domain\Shipping\Models;

use App\Domain\Shipping\Enums\ShippingCalculation;
use App\Domain\Shipping\Enums\ShippingMethodType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A delivery option inside a zone. Amounts are paisa. Delivery charges are
 * money, so every change is in the activity log (CLAUDE.md §11).
 *
 * @property int $id
 * @property int $shipping_zone_id
 * @property ShippingMethodType $type
 * @property string $title
 * @property ShippingCalculation $calculation
 * @property int $cost
 * @property int $no_class_cost
 * @property int|null $min_order_amount
 * @property bool $is_active
 * @property int $sort_order
 */
class ShippingMethod extends Model
{
    use LogsActivity;

    protected $fillable = ['type', 'title', 'calculation', 'cost', 'no_class_cost', 'min_order_amount', 'is_active', 'sort_order'];

    protected $attributes = ['calculation' => 'order', 'cost' => 0, 'no_class_cost' => 0, 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'type' => ShippingMethodType::class,
            'calculation' => ShippingCalculation::class,
            'cost' => 'integer',
            'no_class_cost' => 'integer',
            'min_order_amount' => 'integer',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class, 'shipping_zone_id');
    }

    public function classCosts(): HasMany
    {
        return $this->hasMany(ShippingMethodClassCost::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('shipping')
            ->logOnly(['type', 'title', 'calculation', 'cost', 'no_class_cost', 'min_order_amount', 'is_active'])
            ->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
