<?php

namespace App\Domain\Shipping\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $name
 * @property bool $is_catch_all
 * @property bool $is_active
 * @property int $sort_order
 */
class ShippingZone extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'is_catch_all', 'is_active', 'sort_order'];

    protected $attributes = ['is_catch_all' => false, 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['is_catch_all' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    public function regions(): HasMany
    {
        return $this->hasMany(ShippingZoneRegion::class);
    }

    public function methods(): HasMany
    {
        return $this->hasMany(ShippingMethod::class)->orderBy('sort_order')->orderBy('id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('shipping')
            ->logOnly(['name', 'is_catch_all', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
