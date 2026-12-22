<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\ProductLinkType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $product_id
 * @property int $linked_product_id
 * @property ProductLinkType $type
 * @property int $sort_order
 */
class ProductLink extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['type' => ProductLinkType::class, 'sort_order' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function linkedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'linked_product_id');
    }
}
