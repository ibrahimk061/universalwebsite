<?php

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductLink;

/**
 * Staff-chosen linked products (up-sells, cross-sells, related, frequently
 * bought together) as shoppers may see them: published, with at least one
 * active variant, in the order staff set.
 */
final class LinkedProducts
{
    /**
     * @param  list<int>  $productIds  source products (several for a cart, in priority order)
     * @param  list<int>  $exclude  products never to return (e.g. already in the cart)
     * @return list<Product>
     */
    public function for(array $productIds, ProductLinkType $type, array $exclude = [], int $limit = 8): array
    {
        if ($productIds === []) {
            return [];
        }
        $rows = ProductLink::query()->whereIn('product_id', $productIds)->where('type', $type->value)
            ->get(['product_id', 'linked_product_id', 'sort_order']);
        $rank = array_flip($productIds);
        $ids = $rows->sortBy(fn (ProductLink $l) => [$rank[$l->product_id] ?? PHP_INT_MAX, $l->sort_order])
            ->pluck('linked_product_id')->unique()
            ->reject(fn (int $id) => in_array($id, [...$exclude, ...$productIds], true))
            ->values()->all();
        if ($ids === []) {
            return [];
        }

        $products = Product::query()->published()->whereKey($ids)
            ->whereHas('variants', fn ($q) => $q->where('is_active', true))
            ->with(ProductListing::cardRelations())->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $products->get($id))->filter()->take($limit)->values()->all();
    }
}
