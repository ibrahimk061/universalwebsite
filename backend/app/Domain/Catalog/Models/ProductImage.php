<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Media\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A media-library image attached to a product (optionally to one variant).
 *
 * @property int $id
 * @property int $product_id
 * @property int $media_id
 * @property int|null $variant_id
 * @property string|null $alt_text
 * @property int $sort_order
 */
class ProductImage extends Model
{
    protected $fillable = ['media_id', 'variant_id', 'alt_text', 'sort_order'];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (ProductImage $image) {
            $alt = $image->alt_text === null ? '' : trim(strip_tags($image->alt_text));
            $image->alt_text = $alt === '' ? null : $alt;
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }

    /** Own alt text, else the media item's, else the product name. */
    public function altText(string $fallback): string
    {
        return $this->alt_text ?? $this->media?->alt_text ?? $fallback;
    }
}
