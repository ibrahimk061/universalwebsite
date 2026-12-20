<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\StockStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * One purchasable item: own SKU, prices (paisa) and manual stock status.
 * Price, SKU and stock status changes are audited (CLAUDE.md §11).
 *
 * @property int $id
 * @property int $product_id
 * @property string $sku
 * @property string|null $barcode
 * @property int $regular_price
 * @property int|null $sale_price
 * @property CarbonImmutable|null $sale_starts_at
 * @property CarbonImmutable|null $sale_ends_at
 * @property int|null $cost_price
 * @property StockStatus $stock_status
 * @property int|null $weight_grams
 * @property bool $is_active
 * @property string $combination_hash
 * @property int $sort_order
 */
class ProductVariant extends Model
{
    use LogsActivity;

    protected $guarded = ['id', 'product_id', 'combination_hash'];

    protected $hidden = ['cost_price'];

    protected $attributes = ['stock_status' => 'in_stock', 'is_active' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'regular_price' => 'integer',
            'sale_price' => 'integer',
            'sale_starts_at' => 'immutable_datetime',
            'sale_ends_at' => 'immutable_datetime',
            'cost_price' => 'integer',
            'stock_status' => StockStatus::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('catalog')
            ->logOnly(['sku', 'regular_price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'cost_price', 'stock_status', 'is_active'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function attributeValues(): BelongsToMany
    {
        return $this->belongsToMany(AttributeValue::class, 'variant_attribute_values', 'variant_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class, 'variant_id');
    }

    /** What the customer pays now (paisa): the sale price only inside its schedule. */
    public function currentPrice(?CarbonInterface $at = null): int
    {
        return $this->saleActive($at) ? (int) $this->sale_price : $this->regular_price;
    }

    /** A sale price is set and, if scheduled, it has started and not yet ended. */
    public function saleActive(?CarbonInterface $at = null): bool
    {
        if ($this->sale_price === null) {
            return false;
        }
        $at ??= now();

        return ($this->sale_starts_at === null || $this->sale_starts_at->lessThanOrEqualTo($at))
            && ($this->sale_ends_at === null || $this->sale_ends_at->greaterThan($at));
    }

    /**
     * Variants whose sale is on now, as a query (mirrors saleActive()).
     *
     * @param  Builder<ProductVariant>  $query
     * @return Builder<ProductVariant>
     */
    public static function whereSaleActive(Builder $query, ?CarbonInterface $at = null): Builder
    {
        $at ??= now();

        return $query->whereNotNull('sale_price')
            ->where(fn (Builder $q) => $q->whereNull('sale_starts_at')->orWhere('sale_starts_at', '<=', $at))
            ->where(fn (Builder $q) => $q->whereNull('sale_ends_at')->orWhere('sale_ends_at', '>', $at));
    }

    public function isPurchasable(): bool
    {
        return $this->is_active && $this->stock_status === StockStatus::InStock;
    }
}
