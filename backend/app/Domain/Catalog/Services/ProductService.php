<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Support\Specifications;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Routing\Exceptions\SlugUnavailable;
use App\Domain\Routing\Services\RedirectManager;
use App\Domain\Routing\Services\SlugRegistry;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Tax\Models\VatRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * All product and variant changes. Enforces: one variant for simple products
 * and bundles; unique SKUs and attribute combinations; sale < regular price;
 * root slug namespace + 301s; price and cost permissions; publish checks.
 * Prices are integer paisa.
 */
final class ProductService
{
    public const GENERATOR_WARN_ABOVE = 50;

    public const GENERATOR_HARD_LIMIT = 200;

    private const PRODUCT_FIELDS = [
        'name', 'brand_id', 'attribute_set_id', 'short_description', 'intro_html', 'description_html',
        'bottom_content_html', 'shipping_return_html', 'warranty_html', 'key_features', 'care_instructions', 'age_guidance', 'is_featured', 'is_returnable',
        'specification_groups',
        'weight_grams', 'length_mm', 'width_mm', 'height_mm', 'shipping_class_id',
    ];

    private const VARIANT_FIELDS = ['sku', 'barcode', 'regular_price', 'sale_price', 'sale_starts_at', 'sale_ends_at', 'cost_price', 'stock_status', 'weight_grams', 'is_active', 'sort_order'];

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function withCleanSpecifications(array $data): array
    {
        if (array_key_exists('specification_groups', $data)) {
            $groups = Specifications::clean($data['specification_groups']);
            $data['specification_groups'] = $groups === [] ? null : $groups;
        }

        return $data;
    }

    public function __construct(
        private readonly SlugRegistry $slugs,
        private readonly RedirectManager $redirects,
        private readonly ProductMerchandising $merchandising,
    ) {}

    /**
     * @param  array<string, mixed>  $data  see PRODUCT_FIELDS plus type, slug, product_code, status,
     *                                      category_ids, primary_category_id, descriptive_value_ids,
     *                                      variant (simple/bundle), bundle_items (bundle)
     */
    public function create(array $data, User $actor): Product
    {
        $this->authorize($actor, Permission::CatalogManage);
        $type = ProductType::tryFrom((string) ($data['type'] ?? ''))
            ?? throw new ProductRuleViolation('Choose a product type.', 'type');

        return DB::transaction(function () use ($data, $actor, $type) {
            $product = new Product;
            $product->type = $type;
            $data = self::withCleanSpecifications($data);
            $product->fill(array_intersect_key($data, array_flip(self::PRODUCT_FIELDS)));
            $this->checkShippingClass($product);
            $this->applyVatRate($product, $data, $actor);
            $product->name = trim((string) ($data['name'] ?? '')) ?: throw new ProductRuleViolation('Enter a name.', 'name');
            $product->product_code = $this->productCode($data['product_code'] ?? null);
            $product->slug = $this->slug($data, null);
            $product->status = ProductStatus::Draft;
            $product->save();

            $this->claimSlug($product);
            $this->redirects->pathIsLive($product->slug);
            $this->syncCategories($product, $data);
            $this->syncDescriptiveValues($product, $data['descriptive_value_ids'] ?? []);

            if ($type !== ProductType::Variable) {
                $this->createSingleVariant($product, (array) ($data['variant'] ?? []), $actor);
            }
            if ($type === ProductType::Bundle) {
                $this->syncBundleItems($product, (array) ($data['bundle_items'] ?? []));
            }
            $this->syncMerchandising($product, $data);

            $this->refreshPriceRange($product);
            $this->setStatus($product, ProductStatus::tryFrom((string) ($data['status'] ?? 'draft')) ?? ProductStatus::Draft);

            return $product->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  same keys as create(), all optional; type cannot change
     */
    public function update(Product $product, array $data, User $actor): Product
    {
        $this->authorize($actor, Permission::CatalogManage);

        if (isset($data['type']) && $data['type'] !== $product->type->value) {
            throw new ProductRuleViolation('The product type cannot be changed after creation.', 'type');
        }

        return DB::transaction(function () use ($product, $data, $actor) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());
            $oldSlug = $product->slug;

            $data = self::withCleanSpecifications($data);
            $product->fill(array_intersect_key($data, array_flip(self::PRODUCT_FIELDS)));
            $this->checkShippingClass($product);
            $this->applyVatRate($product, $data, $actor);
            if (array_key_exists('product_code', $data)) {
                $product->product_code = $this->productCode($data['product_code'], $product);
            }
            if (array_key_exists('slug', $data)) {
                $product->slug = $this->slug($data, $product);
            }
            $product->save();

            if ($product->slug !== $oldSlug) {
                $this->claimSlug($product);
                $this->redirects->moved($oldSlug, $product->slug);
            }
            if (array_key_exists('category_ids', $data) || array_key_exists('primary_category_id', $data)) {
                $this->syncCategories($product, $data);
            }
            if (array_key_exists('descriptive_value_ids', $data)) {
                $this->syncDescriptiveValues($product, (array) $data['descriptive_value_ids']);
            }
            if (array_key_exists('bundle_items', $data) && $product->type === ProductType::Bundle) {
                $this->syncBundleItems($product, (array) $data['bundle_items']);
            }
            $this->syncMerchandising($product, $data);
            if (isset($data['status'])) {
                $this->setStatus($product, ProductStatus::tryFrom((string) $data['status'])
                    ?? throw new ProductRuleViolation('Unknown status.', 'status'));
            }

            return $product->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data  VARIANT_FIELDS
     */
    public function updateVariant(ProductVariant $variant, array $data, User $actor): ProductVariant
    {
        $this->authorize($actor, Permission::CatalogManage);

        return DB::transaction(function () use ($variant, $data, $actor) {
            $variant = ProductVariant::query()->lockForUpdate()->findOrFail($variant->getKey());
            $this->fillVariant($variant, $data, $actor);
            $variant->save();

            $product = $variant->product;
            $this->refreshPriceRange($product);
            if ($product->status === ProductStatus::Active && ! $product->variants()->where('is_active', true)->exists()) {
                throw new ProductRuleViolation('A published product needs at least one active variant. Unpublish it first.', 'is_active');
            }

            return $variant;
        });
    }

    /**
     * Create the missing variants for every combination of the chosen values.
     * Existing combinations (and their SKUs and prices) are never touched.
     *
     * @param  array<int, list<int>>  $selection  attribute_id => [attribute_value_id, …]
     */
    public function generateVariants(Product $product, array $selection, int $regularPrice, User $actor, bool $confirmLarge = false): VariantGenerationResult
    {
        $this->authorize($actor, Permission::CatalogManage);
        $this->authorize($actor, Permission::PricesManage);

        if ($product->type !== ProductType::Variable) {
            throw new ProductRuleViolation('Only products with variants can generate variants.', 'type');
        }
        if ($regularPrice <= 0) {
            throw new ProductRuleViolation('Enter a regular price above zero.', 'regular_price');
        }

        $valuesByAttribute = $this->validateSelection($selection);
        $combinations = $this->cartesian(array_values($valuesByAttribute));
        $total = count($combinations);

        if ($total > self::GENERATOR_HARD_LIMIT) {
            throw new ProductRuleViolation("That makes {$total} variants. The limit is ".self::GENERATOR_HARD_LIMIT.'. Choose fewer values.', 'selection');
        }
        if ($total > self::GENERATOR_WARN_ABOVE && ! $confirmLarge) {
            throw new ProductRuleViolation("That makes {$total} variants (more than ".self::GENERATOR_WARN_ABOVE.'). Confirm to continue.', 'confirm_large');
        }

        return DB::transaction(function () use ($product, $valuesByAttribute, $combinations, $regularPrice, $total) {
            $product = Product::query()->lockForUpdate()->findOrFail($product->getKey());

            $sort = 0;
            foreach (array_keys($valuesByAttribute) as $attributeId) {
                $product->productAttributes()->syncWithoutDetaching([$attributeId => ['is_variation' => true, 'sort_order' => $sort++]]);
            }

            $existing = $product->variants()->pluck('combination_hash')->flip();
            $created = [];
            $skipped = 0;
            $nextSort = (int) $product->variants()->max('sort_order') + 1;

            foreach ($combinations as $values) {
                /** @var list<AttributeValue> $values */
                $hash = $this->combinationHash(array_map(fn (AttributeValue $v) => $v->id, $values));
                if ($existing->has($hash)) {
                    $skipped++;

                    continue;
                }

                $variant = new ProductVariant([
                    'sku' => $this->uniqueSku($product->product_code.'-'.implode('-', array_map(fn (AttributeValue $v) => $v->slug, $values))),
                    'regular_price' => $regularPrice,
                    'stock_status' => StockStatus::InStock,
                    'sort_order' => $nextSort++,
                ]);
                $variant->product_id = $product->id;
                $variant->combination_hash = $hash;
                $variant->save();
                $variant->attributeValues()->sync(array_map(fn (AttributeValue $v) => $v->id, $values));
                $created[] = $variant->sku;
            }

            $this->refreshPriceRange($product);

            return new VariantGenerationResult($created, $skipped, $total);
        });
    }

    private function saleTime(mixed $value, string $field): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof CarbonInterface) {
            return CarbonImmutable::instance($value)->utc();
        }
        try {
            return CarbonImmutable::parse((string) $value)->utc();
        } catch (Throwable) {
            throw new ProductRuleViolation('Enter a valid date and time.', $field);
        }
    }

    /**
     * Products whose stored price range no longer matches their prices right
     * now because a scheduled sale started or ended. Run every minute by the
     * scheduler; returns how many products changed.
     */
    public function refreshScheduledSalePrices(): int
    {
        $changed = 0;
        Product::query()
            ->whereHas('variants', fn ($q) => $q->where(fn ($q) => $q->whereNotNull('sale_starts_at')->orWhereNotNull('sale_ends_at')))
            ->with(['variants' => fn ($q) => $q->where('is_active', true)])
            ->chunkById(200, function ($products) use (&$changed) {
                foreach ($products as $product) {
                    $prices = $product->variants->map(fn (ProductVariant $v) => $v->currentPrice());
                    $min = $prices->isEmpty() ? null : $prices->min();
                    $max = $prices->isEmpty() ? null : $prices->max();
                    if ($product->min_price !== $min || $product->max_price !== $max) {
                        $product->forceFill(['min_price' => $min, 'max_price' => $max])->saveQuietly();
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    public function refreshPriceRange(Product $product): void
    {
        $prices = $product->variants()->where('is_active', true)->get()
            ->map(fn (ProductVariant $v) => $v->currentPrice());

        $product->forceFill([
            'min_price' => $prices->isEmpty() ? null : $prices->min(),
            'max_price' => $prices->isEmpty() ? null : $prices->max(),
        ])->saveQuietly();
    }

    // ---------------------------------------------------------------------

    private function setStatus(Product $product, ProductStatus $status): void
    {
        if ($status === ProductStatus::Active) {
            if ($product->primary_category_id === null) {
                throw new ProductRuleViolation('Choose a category before publishing.', 'primary_category_id');
            }
            if (! $product->variants()->where('is_active', true)->exists()) {
                throw new ProductRuleViolation('Add at least one active variant with a price before publishing.', 'status');
            }
        }

        $product->forceFill(['status' => $status])->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createSingleVariant(Product $product, array $data, User $actor): void
    {
        $variant = new ProductVariant;
        $variant->product_id = $product->id;
        $variant->combination_hash = $this->combinationHash([]);
        $this->fillVariant($variant, $data + ['sku' => $product->product_code], $actor);
        $variant->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function fillVariant(ProductVariant $variant, array $data, User $actor): void
    {
        $data = array_intersect_key($data, array_flip(self::VARIANT_FIELDS));

        foreach (['regular_price', 'sale_price', 'cost_price', 'weight_grams'] as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                if (array_key_exists($field, $data)) {
                    $data[$field] = null;
                }

                continue;
            }
            if (! is_int($data[$field]) && ! (is_string($data[$field]) && ctype_digit($data[$field]))) {
                throw new ProductRuleViolation('Amounts must be whole numbers of paisa.', $field);
            }
            $data[$field] = (int) $data[$field];
        }

        foreach (['sale_starts_at', 'sale_ends_at'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = $this->saleTime($data[$field], $field);
            }
        }

        foreach (['regular_price', 'sale_price', 'sale_starts_at', 'sale_ends_at'] as $field) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $old = $variant->exists ? $variant->{$field} : null;
            $new = $data[$field];
            $same = $old instanceof CarbonInterface && $new instanceof CarbonInterface ? $old->equalTo($new) : $old === $new;
            if (! $same) {
                $this->authorize($actor, Permission::PricesManage, $field);
            }
        }
        if (array_key_exists('cost_price', $data) && $variant->cost_price !== $data['cost_price']) {
            $this->authorize($actor, Permission::PricesViewCost, 'cost_price');
        }
        if (array_key_exists('stock_status', $data) && $variant->exists && $variant->stock_status->value !== (string) $data['stock_status']) {
            $this->authorize($actor, Permission::StockStatusManage, 'stock_status');
        }

        if (array_key_exists('sku', $data)) {
            $sku = strtoupper(trim((string) $data['sku']));
            if (preg_match('/^[A-Z0-9][A-Z0-9\-_.]{0,63}$/', $sku) !== 1) {
                throw new ProductRuleViolation('SKU may contain letters, numbers, - _ . (max 64).', 'sku');
            }
            if (ProductVariant::query()->where('sku', $sku)->when($variant->exists, fn ($q) => $q->whereKeyNot($variant->id))->exists()) {
                throw new ProductRuleViolation("SKU {$sku} is already used.", 'sku');
            }
            $data['sku'] = $sku;
        }
        if (array_key_exists('stock_status', $data)) {
            $data['stock_status'] = StockStatus::tryFrom((string) $data['stock_status'])
                ?? throw new ProductRuleViolation('Unknown stock status.', 'stock_status');
        }

        $variant->fill($data);

        if (! is_int($variant->regular_price) || $variant->regular_price <= 0) {
            throw new ProductRuleViolation('Enter a regular price above zero.', 'regular_price');
        }
        if ($variant->sale_price !== null && ($variant->sale_price <= 0 || $variant->sale_price >= $variant->regular_price)) {
            throw new ProductRuleViolation('The sale price must be above zero and lower than the regular price.', 'sale_price');
        }
        if ($variant->sale_price === null && ($variant->sale_starts_at !== null || $variant->sale_ends_at !== null)) {
            throw new ProductRuleViolation('Set a sale price before giving the sale dates.', 'sale_price');
        }
        if ($variant->sale_starts_at !== null && $variant->sale_ends_at !== null && $variant->sale_ends_at->lessThanOrEqualTo($variant->sale_starts_at)) {
            throw new ProductRuleViolation('The sale must end after it starts.', 'sale_ends_at');
        }
        if ($variant->cost_price !== null && $variant->cost_price < 0) {
            throw new ProductRuleViolation('Cost price cannot be negative.', 'cost_price');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncCategories(Product $product, array $data): void
    {
        $ids = array_values(array_unique(array_map('intval', (array) ($data['category_ids'] ?? $product->categories()->pluck('categories.id')->all()))));
        if (count($ids) !== Category::query()->whereKey($ids)->count()) {
            throw new ProductRuleViolation('One of the selected categories does not exist.', 'category_ids');
        }

        $primary = $data['primary_category_id'] ?? $product->primary_category_id ?? ($ids[0] ?? null);
        $primary = $primary === null || $primary === '' ? null : (int) $primary;
        if ($primary !== null && ! in_array($primary, $ids, true)) {
            $ids[] = $primary;
            if (! Category::query()->whereKey($primary)->exists()) {
                throw new ProductRuleViolation('The main category does not exist.', 'primary_category_id');
            }
        }

        $product->categories()->sync($ids);
        $product->forceFill(['primary_category_id' => $primary])->save();
    }

    /**
     * @param  array<int|string>  $valueIds
     */
    private function syncDescriptiveValues(Product $product, array $valueIds): void
    {
        $valueIds = array_values(array_unique(array_map('intval', $valueIds)));
        $values = AttributeValue::query()->with('attribute')->whereKey($valueIds)->get();

        if ($values->count() !== count($valueIds)) {
            throw new ProductRuleViolation('One of the selected attribute values does not exist.', 'descriptive_value_ids');
        }
        if ($values->contains(fn (AttributeValue $v) => $v->attribute->is_variation)) {
            throw new ProductRuleViolation('Variant attributes (like size) are set on variants, not here.', 'descriptive_value_ids');
        }

        $product->attributeValues()->sync($valueIds);
        foreach ($values->pluck('attribute_id')->unique()->values() as $i => $attributeId) {
            $product->productAttributes()->syncWithoutDetaching([$attributeId => ['is_variation' => false, 'sort_order' => 100 + $i]]);
        }
    }

    /**
     * @param  list<array{component_variant_id: int|string, quantity?: int|string}>  $items
     */
    private function syncBundleItems(Product $product, array $items): void
    {
        $product->bundleItems()->delete();

        foreach (array_values($items) as $i => $item) {
            $component = ProductVariant::query()->with('product')->find((int) ($item['component_variant_id'] ?? 0))
                ?? throw new ProductRuleViolation('A bundle item no longer exists.', 'bundle_items');
            if ($component->product_id === $product->id || $component->product->type === ProductType::Bundle) {
                throw new ProductRuleViolation('A bundle cannot contain itself or another bundle.', 'bundle_items');
            }
            $qty = (int) ($item['quantity'] ?? 1);
            if ($qty < 1 || $qty > 99) {
                throw new ProductRuleViolation('Bundle item quantity must be between 1 and 99.', 'bundle_items');
            }

            $product->bundleItems()->updateOrCreate(
                ['component_variant_id' => $component->id],
                ['quantity' => $qty, 'sort_order' => $i],
            );
        }
    }

    /**
     * @param  array<int, list<int>>  $selection
     * @return array<int, list<AttributeValue>> attribute_id => values, in attribute order
     */
    private function validateSelection(array $selection): array
    {
        $selection = array_filter($selection, fn ($ids) => is_array($ids) && $ids !== []);
        if ($selection === []) {
            throw new ProductRuleViolation('Choose at least one value for a variant attribute.', 'selection');
        }

        $attributes = Attribute::query()->whereKey(array_keys($selection))->orderBy('sort_order')->get();
        $result = [];
        foreach ($attributes as $attribute) {
            if (! $attribute->is_variation) {
                throw new ProductRuleViolation("\"{$attribute->name}\" does not create variants.", 'selection');
            }
            $ids = array_values(array_unique(array_map('intval', $selection[$attribute->id])));
            $values = $attribute->values()->whereKey($ids)->get();
            if ($values->count() !== count($ids)) {
                throw new ProductRuleViolation("A selected value does not belong to \"{$attribute->name}\".", 'selection');
            }
            $result[$attribute->id] = $values->all();
        }
        if (count($result) !== count($selection)) {
            throw new ProductRuleViolation('One of the selected attributes does not exist.', 'selection');
        }

        return $result;
    }

    /**
     * @param  list<list<AttributeValue>>  $lists
     * @return list<list<AttributeValue>>
     */
    private function cartesian(array $lists): array
    {
        $result = [[]];
        foreach ($lists as $values) {
            $next = [];
            foreach ($result as $prefix) {
                foreach ($values as $value) {
                    $next[] = [...$prefix, $value];
                }
            }
            $result = $next;
        }

        return $result;
    }

    /** @param list<int> $valueIds */
    private function combinationHash(array $valueIds): string
    {
        sort($valueIds);

        return hash('sha256', implode(',', $valueIds));
    }

    private function uniqueSku(string $base): string
    {
        $base = substr(strtoupper($base), 0, 60);
        $sku = $base;
        for ($n = 2; ProductVariant::query()->where('sku', $sku)->exists(); $n++) {
            $sku = $base.'-'.$n;
        }

        return $sku;
    }

    private function productCode(mixed $code, ?Product $except = null): string
    {
        $code = strtoupper(trim((string) $code));
        if (preg_match('/^[A-Z0-9][A-Z0-9\-_]{0,47}$/', $code) !== 1) {
            throw new ProductRuleViolation('Product code may contain letters, numbers, - and _ (max 48).', 'product_code');
        }
        if (Product::query()->where('product_code', $code)->when($except, fn ($q) => $q->whereKeyNot($except->id))->exists()) {
            throw new ProductRuleViolation("Product code {$code} is already used.", 'product_code');
        }

        return $code;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function slug(array $data, ?Product $product): string
    {
        $slug = isset($data['slug']) && is_string($data['slug']) && trim($data['slug']) !== ''
            ? mb_strtolower(trim($data['slug']))
            : ($product?->slug ?? SlugRegistry::suggest((string) ($data['name'] ?? '')));

        if ($slug === '' || ! SlugRegistry::isValidFormat($slug)) {
            throw new ProductRuleViolation('Enter a URL slug: lowercase English letters, numbers and single hyphens.', 'slug');
        }
        if (! $this->slugs->isAvailable($slug, $product)) {
            throw new ProductRuleViolation(
                SlugRegistry::isReserved($slug) ? SlugUnavailable::reserved($slug)->getMessage() : SlugUnavailable::taken($slug)->getMessage(),
                'slug',
            );
        }

        return $slug;
    }

    private function claimSlug(Product $product): void
    {
        try {
            $this->slugs->claim($product->slug, $product);
        } catch (SlugUnavailable $e) {
            throw new ProductRuleViolation($e->getMessage(), 'slug');
        }
    }

    /**
     * VAT rate changes what the customer pays, so it needs prices.manage.
     *
     * @param  array<string, mixed>  $data
     */
    private function applyVatRate(Product $product, array $data, User $actor): void
    {
        if (! array_key_exists('vat_rate_id', $data)) {
            return;
        }
        $id = $data['vat_rate_id'] === null || $data['vat_rate_id'] === '' ? null : (int) $data['vat_rate_id'];
        if ($id === $product->vat_rate_id) {
            return;
        }
        $this->authorize($actor, Permission::PricesManage, 'vat_rate_id');
        if ($id !== null && ! VatRate::query()->whereKey($id)->where('is_active', true)->exists()) {
            throw new ProductRuleViolation('Choose an active VAT rate.', 'vat_rate_id');
        }
        $product->vat_rate_id = $id;
    }

    private function checkShippingClass(Product $product): void
    {
        if ($product->shipping_class_id !== null && ! ShippingClass::query()->whereKey($product->shipping_class_id)->exists()) {
            throw new ProductRuleViolation('Choose an existing shipping class.', 'shipping_class_id');
        }
    }

    /** images (main first), links (type => ids) and tag_names, each only when given. */
    private function syncMerchandising(Product $product, array $data): void
    {
        if (array_key_exists('images', $data)) {
            $this->merchandising->syncImages($product, array_values((array) $data['images']));
        }
        if (array_key_exists('links', $data)) {
            $this->merchandising->syncLinks($product, (array) $data['links']);
        }
        if (array_key_exists('tag_names', $data)) {
            $this->merchandising->syncTags($product, array_values((array) $data['tag_names']));
        }
    }

    private function authorize(User $actor, Permission $permission, string $field = 'permission'): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can($permission->value)) {
            throw new ProductRuleViolation('You do not have permission to change this ('.$permission->value.').', $field);
        }
    }
}
