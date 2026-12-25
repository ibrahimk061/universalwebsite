<?php

namespace App\Domain\Wishlist\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\ProductListing;
use App\Domain\Wishlist\Models\WishlistItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * A signed-in customer's saved products. Only products shoppers can see
 * (published, at least one active variant) can be added or are returned;
 * a product that is unpublished later simply drops out of the list.
 */
final class WishlistService
{
    public const MAX_ITEMS = 200;

    /** @return list<Product> newest first */
    public function products(User $user): array
    {
        $ids = WishlistItem::query()->where('user_id', $user->id)->orderByDesc('created_at')->orderByDesc('id')->pluck('product_id')->all();
        if ($ids === []) {
            return [];
        }
        $products = $this->visible()->whereKey($ids)->with(ProductListing::cardRelations())->get()->keyBy('id');

        return collect($ids)->map(fn (int $id) => $products->get($id))->filter()->values()->all();
    }

    /** @return list<int> */
    public function ids(User $user): array
    {
        return WishlistItem::query()->where('user_id', $user->id)
            ->whereIn('product_id', $this->visible()->select('products.id'))->pluck('product_id')->map(fn ($id) => (int) $id)->all();
    }

    public function add(User $user, int $productId): void
    {
        if (! $this->visible()->whereKey($productId)->exists()) {
            throw ValidationException::withMessages(['product_id' => 'This product is not available.']);
        }
        if (WishlistItem::query()->where('user_id', $user->id)->count() >= self::MAX_ITEMS) {
            throw ValidationException::withMessages(['product_id' => 'Your wishlist is full ('.self::MAX_ITEMS.' items). Remove something first.']);
        }
        try {
            WishlistItem::query()->firstOrCreate(['user_id' => $user->id, 'product_id' => $productId]);
        } catch (UniqueConstraintViolationException) {
            // added twice at the same moment: already there
        }
    }

    public function remove(User $user, int $productId): void
    {
        WishlistItem::query()->where('user_id', $user->id)->where('product_id', $productId)->delete();
    }

    /** @return Builder<Product> */
    private function visible()
    {
        return Product::query()->published()->whereHas('variants', fn ($q) => $q->where('is_active', true));
    }
}
