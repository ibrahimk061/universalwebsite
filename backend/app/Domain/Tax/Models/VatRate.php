<?php

namespace App\Domain\Tax\Models;

use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * @property int $id
 * @property string $name
 * @property int $rate_bp basis points, 1500 = 15.00%
 * @property bool $is_default
 * @property bool $is_active
 * @property int $sort_order
 */
class VatRate extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'rate_bp', 'is_active', 'sort_order'];

    protected $attributes = ['is_default' => false, 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['rate_bp' => 'integer', 'is_default' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer'];
    }

    /** "15", "7.5" */
    public function percent(): string
    {
        return rtrim(rtrim(number_format($this->rate_bp / 100, 2, '.', ''), '0'), '.');
    }

    public function label(): string
    {
        return $this->name.' ('.$this->percent().'%)';
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('tax')
            ->logOnly(['name', 'rate_bp', 'is_default', 'is_active'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
