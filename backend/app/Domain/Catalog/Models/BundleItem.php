<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What is inside a bundle / gift set (display + order snapshot only).
 *
 * @property int $id
 * @property int $bundle_product_id
 * @property int $component_variant_id
 * @property int $quantity
 * @property int $sort_order
 */
class BundleItem extends Model
{
    protected $fillable = ['component_variant_id', 'quantity', 'sort_order'];

    protected function casts(): array
    {
        return ['quantity' => 'integer', 'sort_order' => 'integer'];
    }

    public function bundle(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'bundle_product_id');
    }

    public function componentVariant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'component_variant_id');
    }
}
