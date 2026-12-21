<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use App\Support\Money\Money;
use Illuminate\Support\Collection;

/**
 * Shared pieces of the product card and product page (API_CONTRACT §2).
 * Expects `variants` loaded with active variants only and `images.media`.
 */
final class ProductPayload
{
    /**
     * @return array{id: int, url: string, alt: string, width: int|null, height: int|null, variant_id: int|null}|null
     */
    public static function image(?ProductImage $image, string $fallbackAlt): ?array
    {
        if ($image === null || $image->media === null) {
            return null;
        }

        return [
            'id' => $image->id,
            'url' => $image->media->url(),
            'alt' => $image->altText($fallbackAlt),
            'width' => $image->media->width,
            'height' => $image->media->height,
            'variant_id' => $image->variant_id,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function card(Product $product): array
    {
        /** @var Collection<int, ProductVariant> $variants */
        $variants = $product->variants;
        $main = $product->images->firstWhere('variant_id', null) ?? $product->images->first();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'url' => $product->url(),
            'name' => $product->name,
            'type' => $product->type->value,
            'image' => self::image($main, $product->name),
            'price' => self::priceRange($variants),
            'availability' => self::availability($variants),
            'brand' => $product->brand !== null && $product->brand->is_active
                ? ['name' => $product->brand->name, 'slug' => $product->brand->slug]
                : null,
            'rating' => self::rating($product),
        ];
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     * @return array{min: array<string, mixed>, max: array<string, mixed>, regular_min: array<string, mixed>, on_sale: bool, discount_percent: int|null, sale_ends_at: string|null}|null
     */
    public static function priceRange(Collection $variants): ?array
    {
        if ($variants->isEmpty()) {
            return null;
        }

        $now = now();
        $current = $variants->map(fn (ProductVariant $v) => $v->currentPrice($now));
        $onSale = $variants->filter(fn (ProductVariant $v) => $v->saleActive($now));
        // Soonest real end of a running sale, for "ends in" labels; null when no running sale has an end.
        $endsAt = $onSale->pluck('sale_ends_at')->filter()->sort()->first();

        return [
            'min' => Money::toArray((int) $current->min()),
            'max' => Money::toArray((int) $current->max()),
            'regular_min' => Money::toArray((int) $variants->min('regular_price')),
            'on_sale' => $onSale->isNotEmpty(),
            // Biggest saving among the variants on sale, rounded down so a badge never overstates it.
            'discount_percent' => $onSale->isEmpty() ? null : (int) $onSale->max(
                fn (ProductVariant $v) => $v->regular_price > 0 ? intdiv(($v->regular_price - $v->currentPrice($now)) * 100, $v->regular_price) : 0
            ),
            'sale_ends_at' => $endsAt?->toIso8601ZuluString(),
        ];
    }

    /**
     * @param  Collection<int, ProductVariant>  $variants
     */
    public static function availability(Collection $variants): string
    {
        return $variants->contains(fn (ProductVariant $v) => $v->stock_status === StockStatus::InStock)
            ? StockStatus::InStock->value
            : StockStatus::OutOfStock->value;
    }

    /**
     * Approved-review summary, or null when there are none (never a made-up rating).
     *
     * @return array{average: float, count: int}|null
     */
    public static function rating(Product $p): ?array
    {
        return $p->reviews_count > 0 && $p->rating_avg !== null
            ? ['average' => round((float) $p->rating_avg, 1), 'count' => $p->reviews_count]
            : null;
    }
}
