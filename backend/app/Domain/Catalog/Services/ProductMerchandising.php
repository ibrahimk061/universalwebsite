<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductTag;
use App\Domain\Media\Models\Media;
use Illuminate\Support\Str;

/**
 * Images, linked products and tags of a product. Called by ProductService
 * inside its transaction, so permission checks and the activity log stay
 * in one place.
 */
final class ProductMerchandising
{
    public const MAX_LINKS_PER_TYPE = 20;

    public const MAX_TAGS = 20;

    public const MAX_IMAGES = 30;

    /**
     * @param  array<string, mixed>  $links  type value => list of product ids, in display order
     */
    public function syncLinks(Product $product, array $links): void
    {
        foreach (ProductLinkType::cases() as $type) {
            if (! array_key_exists($type->value, $links)) {
                continue;
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', (array) $links[$type->value]))));
            $field = 'links.'.$type->value;
            if (in_array($product->id, $ids, true)) {
                throw new ProductRuleViolation('A product cannot be linked to itself.', $field);
            }
            if (count($ids) > self::MAX_LINKS_PER_TYPE) {
                throw new ProductRuleViolation('Choose at most '.self::MAX_LINKS_PER_TYPE.' products.', $field);
            }
            if (count($ids) !== Product::query()->whereKey($ids)->count()) {
                throw new ProductRuleViolation('One of the chosen products no longer exists.', $field);
            }

            $product->links()->where('type', $type->value)->delete();
            foreach ($ids as $i => $id) {
                $product->links()->create(['linked_product_id' => $id, 'type' => $type->value, 'sort_order' => $i]);
            }
        }
    }

    /** @param  list<string>  $names */
    public function syncTags(Product $product, array $names): void
    {
        $clean = [];
        foreach ($names as $name) {
            $name = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $name)) ?? '');
            $slug = Str::slug($name);
            if ($name === '' || $slug === '') {
                continue;
            }
            if (mb_strlen($name) > 64) {
                throw new ProductRuleViolation('A tag can be at most 64 characters.', 'tag_names');
            }
            $clean[$slug] ??= $name;
        }
        if (count($clean) > self::MAX_TAGS) {
            throw new ProductRuleViolation('Use at most '.self::MAX_TAGS.' tags.', 'tag_names');
        }

        $ids = [];
        foreach ($clean as $slug => $name) {
            $ids[] = ProductTag::query()->firstOrCreate(['slug' => mb_substr($slug, 0, 80)], ['name' => $name])->id;
        }
        $product->tags()->sync($ids);
    }

    /**
     * Main image first, then the gallery, in order.
     *
     * @param  list<array{media_id?: mixed, alt_text?: mixed, variant_id?: mixed}>  $images
     */
    public function syncImages(Product $product, array $images): void
    {
        $rows = [];
        foreach ($images as $image) {
            $mediaId = (int) ($image['media_id'] ?? 0);
            if ($mediaId === 0) {
                continue;
            }
            $rows[] = [
                'media_id' => $mediaId,
                'alt_text' => ($alt = trim(strip_tags((string) ($image['alt_text'] ?? '')))) === '' ? null : mb_substr($alt, 0, 191),
                'variant_id' => filled($image['variant_id'] ?? null) ? (int) $image['variant_id'] : null,
            ];
        }
        if (count($rows) > self::MAX_IMAGES) {
            throw new ProductRuleViolation('Use at most '.self::MAX_IMAGES.' images.', 'gallery');
        }

        $mediaIds = array_unique(array_column($rows, 'media_id'));
        $valid = Media::query()->whereKey($mediaIds)->where('mime_type', 'like', 'image/%')->count();
        if ($valid !== count($mediaIds)) {
            throw new ProductRuleViolation('Choose images from the media library.', 'gallery');
        }
        $variantIds = array_filter(array_unique(array_column($rows, 'variant_id')));
        if ($variantIds !== [] && $product->variants()->whereKey($variantIds)->count() !== count($variantIds)) {
            throw new ProductRuleViolation('An image is linked to a variant of another product.', 'gallery');
        }

        $product->images()->delete();
        foreach ($rows as $i => $row) {
            $product->images()->create($row + ['sort_order' => $i]);
        }
    }
}
