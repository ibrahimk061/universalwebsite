<?php

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Published products for the storefront, with the filters from
 * docs/API_CONTRACT.md §2 (GET /products).
 */
final class ProductListing
{
    public const SORTS = ['newest', 'price_asc', 'price_desc'];

    public const MAX_PER_PAGE = 48;

    /**
     * @param  array{category?: Category|null, brands?: list<string>, attr?: array<string, list<string>>,
     *               price_min?: int|null, price_max?: int|null, in_stock?: bool, sort?: string|null,
     *               per_page?: int, page?: int}  $filters
     */
    public function paginate(array $filters): LengthAwarePaginator
    {
        $perPage = max(1, min(self::MAX_PER_PAGE, (int) ($filters['per_page'] ?? 24)));

        return $this->query($filters)
            ->with(self::cardRelations())
            ->paginate($perPage, ['*'], 'page', max(1, (int) ($filters['page'] ?? 1)));
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    public function query(array $filters): Builder
    {
        $query = Product::query()->published()
            ->whereHas('variants', fn (Builder $v) => $v->where('is_active', true));

        if (($category = $filters['category'] ?? null) instanceof Category) {
            // A category page lists products of that category and all its sub-categories.
            $ids = Category::query()
                ->where('path', $category->path)
                ->orWhere('path', 'like', self::likePrefix($category->path).'/%')
                ->pluck('id');
            $query->whereHas('categories', fn (Builder $c) => $c->whereIn('categories.id', $ids));
        }

        if (! empty($filters['brands'])) {
            $query->whereHas('brand', fn (Builder $b) => $b->whereIn('slug', $filters['brands'])->where('is_active', true));
        }

        foreach ((array) ($filters['attr'] ?? []) as $attributeSlug => $valueSlugs) {
            $valueSlugs = array_values(array_filter((array) $valueSlugs, 'is_string'));
            if ($valueSlugs === []) {
                continue;
            }
            $match = fn (Builder $v) => $v->whereIn('slug', $valueSlugs)
                ->whereHas('attribute', fn (Builder $a) => $a->where('slug', $attributeSlug));
            // Variation values live on active variants; descriptive values on the product.
            $query->where(fn (Builder $q) => $q
                ->whereHas('variants', fn (Builder $v) => $v->where('is_active', true)->whereHas('attributeValues', $match))
                ->orWhereHas('attributeValues', $match));
        }

        if (isset($filters['price_min'])) {
            $query->where('max_price', '>=', (int) $filters['price_min']);
        }
        if (isset($filters['price_max'])) {
            $query->where('min_price', '<=', (int) $filters['price_max']);
        }
        if (! empty($filters['in_stock'])) {
            $query->whereHas('variants', fn (Builder $v) => $v->where('is_active', true)->where('stock_status', StockStatus::InStock->value));
        }

        match ($filters['sort'] ?? 'newest') {
            'price_asc' => $query->orderBy('min_price')->orderByDesc('id'),
            'price_desc' => $query->orderByDesc('max_price')->orderByDesc('id'),
            default => $query->orderByDesc('created_at')->orderByDesc('id'),
        };

        return $query;
    }

    /**
     * Filter options for a category page: filterable attributes and brands
     * that actually occur among its published products, plus the price range.
     *
     * @return array{brands: list<array{slug: string, name: string}>, attributes: list<array{slug: string, name: string, values: list<array{slug: string, label: string}>}>, price: array{min: int|null, max: int|null}}
     */
    public function filtersFor(Category $category): array
    {
        $productIds = $this->query(['category' => $category])->pluck('products.id');

        $brands = Brand::query()->where('is_active', true)
            ->whereIn('id', Product::query()->whereIn('id', $productIds)->whereNotNull('brand_id')->distinct()->pluck('brand_id'))
            ->orderBy('sort_order')->orderBy('name')
            ->get(['slug', 'name'])
            ->map(fn (Brand $b) => ['slug' => $b->slug, 'name' => $b->name])->all();

        $attributes = Attribute::query()->where('is_filterable', true)->orderBy('sort_order')
            ->with(['values' => fn ($v) => $v->where(fn ($q) => $q
                ->whereIn('id', fn ($s) => $s->select('attribute_value_id')->from('variant_attribute_values')
                    ->join('product_variants', 'product_variants.id', '=', 'variant_attribute_values.variant_id')
                    ->where('product_variants.is_active', true)
                    ->whereIn('product_variants.product_id', $productIds))
                ->orWhereIn('id', fn ($s) => $s->select('attribute_value_id')->from('product_attribute_values')
                    ->whereIn('product_id', $productIds)))])
            ->get()
            ->filter(fn (Attribute $a) => $a->values->isNotEmpty())
            ->map(fn (Attribute $a) => [
                'slug' => $a->slug,
                'name' => $a->name,
                'values' => $a->values->map(fn ($v) => ['slug' => $v->slug, 'label' => $v->label])->values()->all(),
            ])->values()->all();

        $range = Product::query()->whereIn('id', $productIds)->selectRaw('MIN(min_price) as lo, MAX(max_price) as hi')->first();

        return [
            'brands' => $brands,
            'attributes' => $attributes,
            'price' => ['min' => $range?->lo === null ? null : (int) $range->lo, 'max' => $range?->hi === null ? null : (int) $range->hi],
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    public static function cardRelations(): array
    {
        return [
            'brand:id,name,slug,is_active',
            'images' => fn ($q) => $q->with('media')->orderBy('sort_order')->orderBy('id'),
            'variants' => fn ($q) => $q->where('is_active', true),
        ];
    }

    private static function likePrefix(string $path): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $path);
    }
}
