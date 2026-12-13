<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Exceptions\CategoryRuleViolation;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Routing\Models\Redirect;
use App\Domain\Routing\Models\Slug;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class ProductServiceTest extends TestCase
{
    use RefreshDatabase;

    private ProductService $service;

    private User $owner;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(ProductService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
    }

    /** @param array<string, mixed> $overrides */
    private function simple(array $overrides = [], ?User $actor = null): Product
    {
        return $this->service->create(array_merge([
            'type' => 'simple',
            'name' => 'Cotton Romper',
            'product_code' => 'rmp-001',
            'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 120000, 'sale_price' => 99000],
        ], $overrides), $actor ?? $this->owner);
    }

    private function variable(string $code = 'TEE-1'): Product
    {
        return $this->service->create([
            'type' => 'variable',
            'name' => 'Baby Tee '.$code,
            'product_code' => $code,
            'category_ids' => [$this->category->id],
        ], $this->owner);
    }

    /** @return array{Attribute, Attribute} */
    private function sizeAndColour(int $sizes = 2, int $colours = 2): array
    {
        $size = Attribute::query()->create(['name' => 'Size', 'slug' => 'size', 'is_variation' => true, 'sort_order' => 1]);
        foreach (range(1, $sizes) as $i) {
            $size->values()->create(['label' => "S{$i}", 'slug' => "s{$i}", 'sort_order' => $i]);
        }
        $colour = Attribute::query()->create(['name' => 'Colour', 'slug' => 'colour', 'is_variation' => true, 'sort_order' => 2]);
        foreach (range(1, $colours) as $i) {
            $colour->values()->create(['label' => "C{$i}", 'slug' => "c{$i}", 'sort_order' => $i]);
        }

        return [$size, $colour];
    }

    private function assertViolation(string $field, callable $fn): void
    {
        try {
            $fn();
            $this->fail('Expected a ProductRuleViolation on '.$field);
        } catch (ProductRuleViolation $e) {
            $this->assertSame($field, $e->field, $e->getMessage());
        }
    }

    public function test_simple_product_gets_exactly_one_variant_and_a_root_url(): void
    {
        $product = $this->simple();

        $this->assertSame('cotton-romper', $product->slug);
        $this->assertSame('RMP-001', $product->product_code);
        $this->assertSame(1, $product->variants()->count());
        $this->assertSame('RMP-001', $product->variants()->value('sku'));
        $this->assertSame([99000, 99000], [$product->min_price, $product->max_price]);
        $this->assertSame($this->category->id, $product->primary_category_id);
        $this->assertTrue(Slug::query()->whereKey('cotton-romper')->where('sluggable_type', 'product')->exists());
        $this->assertSame(ProductStatus::Draft, $product->status);
    }

    public function test_product_slug_cannot_clash_with_a_category_page_or_reserved_word(): void
    {
        $this->assertViolation('slug', fn () => $this->simple(['slug' => 'baby']));
        $this->assertViolation('slug', fn () => $this->simple(['slug' => 'checkout']));
    }

    public function test_slug_change_adds_a_301(): void
    {
        $product = $this->simple();
        $this->service->update($product, ['slug' => 'premium-cotton-romper'], $this->owner);

        $this->assertSame('premium-cotton-romper', Redirect::query()->where('from_path', 'cotton-romper')->value('to_path'));
        $this->assertFalse(Slug::query()->whereKey('cotton-romper')->exists());
    }

    public function test_price_rules(): void
    {
        $this->assertViolation('sale_price', fn () => $this->simple(['variant' => ['regular_price' => 1000, 'sale_price' => 1000]]));
        $this->assertViolation('regular_price', fn () => $this->simple(['variant' => ['regular_price' => 0]]));
        $this->assertViolation('regular_price', fn () => $this->simple(['variant' => ['regular_price' => '12.50']]));
    }

    public function test_product_codes_and_skus_are_unique(): void
    {
        $this->simple();

        $this->assertViolation('product_code', fn () => $this->simple(['name' => 'Other', 'product_code' => 'RMP-001']));
        $this->assertViolation('sku', fn () => $this->simple(['name' => 'Other', 'product_code' => 'RMP-002', 'variant' => ['sku' => 'rmp-001', 'regular_price' => 100]]));
    }

    public function test_publishing_needs_a_category_and_an_active_variant(): void
    {
        $this->assertViolation('primary_category_id', fn () => $this->simple(['category_ids' => [], 'status' => 'active']));

        $tee = $this->variable();
        $this->assertViolation('status', fn () => $this->service->update($tee, ['status' => 'active'], $this->owner));

        $product = $this->simple(['status' => 'active']);
        $this->assertSame(ProductStatus::Active, $product->status);
        $this->assertViolation('is_active', fn () => $this->service->updateVariant($product->variants()->first(), ['is_active' => false], $this->owner));
    }

    public function test_generator_creates_every_combination_with_readable_skus(): void
    {
        [$size, $colour] = $this->sizeAndColour();
        $tee = $this->variable();

        $result = $this->service->generateVariants($tee, [
            $size->id => $size->values->pluck('id')->all(),
            $colour->id => $colour->values->pluck('id')->all(),
        ], 50000, $this->owner);

        $this->assertSame(['TEE-1-S1-C1', 'TEE-1-S1-C2', 'TEE-1-S2-C1', 'TEE-1-S2-C2'], $result->createdSkus);
        $this->assertSame(4, $tee->variants()->count());
        $this->assertSame([50000, 50000], [$tee->fresh()->min_price, $tee->fresh()->max_price]);
        $this->assertSame(2, $tee->variants()->first()->attributeValues()->count());
    }

    public function test_generator_never_overwrites_existing_variants(): void
    {
        [$size, $colour] = $this->sizeAndColour(3, 1);
        $tee = $this->variable();
        $s1 = $size->values[0]->id;
        $c1 = $colour->values[0]->id;

        $this->service->generateVariants($tee, [$size->id => [$s1], $colour->id => [$c1]], 50000, $this->owner);
        $first = $tee->variants()->first();
        $this->service->updateVariant($first, ['sku' => 'CUSTOM-SKU', 'regular_price' => 65000], $this->owner);

        $result = $this->service->generateVariants($tee, [$size->id => $size->values->pluck('id')->all(), $colour->id => [$c1]], 40000, $this->owner);

        $this->assertSame(1, $result->skippedExisting);
        $this->assertCount(2, $result->createdSkus);
        $first->refresh();
        $this->assertSame(['CUSTOM-SKU', 65000], [$first->sku, $first->regular_price]);
        $this->assertSame([40000, 65000], [$tee->fresh()->min_price, $tee->fresh()->max_price]);
    }

    public function test_generator_warns_above_50_and_refuses_above_200(): void
    {
        [$size, $colour] = $this->sizeAndColour(8, 8); // 64
        $tee = $this->variable();
        $selection = [$size->id => $size->values->pluck('id')->all(), $colour->id => $colour->values->pluck('id')->all()];

        $this->assertViolation('confirm_large', fn () => $this->service->generateVariants($tee, $selection, 100, $this->owner));
        $this->assertSame(0, $tee->variants()->count());

        $this->assertSame(64, count($this->service->generateVariants($tee, $selection, 100, $this->owner, confirmLarge: true)->createdSkus));

        $pack = Attribute::query()->create(['name' => 'Pack', 'slug' => 'pack', 'is_variation' => true]);
        foreach (range(1, 4) as $i) {
            $pack->values()->create(['label' => "P{$i}", 'slug' => "p{$i}"]);
        }
        $other = $this->variable('TEE-2');
        $this->assertViolation('selection', fn () => $this->service->generateVariants($other, $selection + [$pack->id => $pack->values->pluck('id')->all()], 100, $this->owner, true));
    }

    public function test_generator_rejects_descriptive_attributes_and_foreign_values(): void
    {
        [$size, $colour] = $this->sizeAndColour();
        $material = Attribute::query()->create(['name' => 'Material', 'slug' => 'material']);
        $cotton = $material->values()->create(['label' => 'Cotton', 'slug' => 'cotton']);
        $tee = $this->variable();

        $this->assertViolation('selection', fn () => $this->service->generateVariants($tee, [$material->id => [$cotton->id]], 100, $this->owner));
        $this->assertViolation('selection', fn () => $this->service->generateVariants($tee, [$size->id => [$colour->values[0]->id]], 100, $this->owner));
    }

    public function test_descriptive_values_reject_variation_attributes(): void
    {
        [$size] = $this->sizeAndColour();
        $material = Attribute::query()->create(['name' => 'Material', 'slug' => 'material']);
        $cotton = $material->values()->create(['label' => 'Cotton', 'slug' => 'cotton']);

        $product = $this->simple(['descriptive_value_ids' => [$cotton->id]]);
        $this->assertSame([$cotton->id], $product->attributeValues()->pluck('attribute_values.id')->all());

        $this->assertViolation('descriptive_value_ids', fn () => $this->service->update($product, ['descriptive_value_ids' => [$size->values[0]->id]], $this->owner));
    }

    public function test_bundle_lists_contents_and_cannot_nest(): void
    {
        $romper = $this->simple();
        $bib = $this->simple(['name' => 'Bib', 'product_code' => 'BIB-1']);

        $gift = $this->service->create([
            'type' => 'bundle',
            'name' => 'Newborn Gift Set',
            'product_code' => 'GIFT-1',
            'variant' => ['regular_price' => 200000],
            'bundle_items' => [
                ['component_variant_id' => $romper->variants()->value('id'), 'quantity' => 2],
                ['component_variant_id' => $bib->variants()->value('id'), 'quantity' => 1],
            ],
        ], $this->owner);

        $this->assertSame([2, 1], $gift->bundleItems()->pluck('quantity')->all());
        $this->assertSame(1, $gift->variants()->count());

        $this->assertViolation('bundle_items', fn () => $this->service->update($gift, ['bundle_items' => [['component_variant_id' => $gift->variants()->value('id')]]], $this->owner));
        $this->assertViolation('bundle_items', fn () => $this->service->update($gift, ['bundle_items' => [['component_variant_id' => $bib->variants()->value('id'), 'quantity' => 100]]], $this->owner));
    }

    public function test_permissions_for_catalog_prices_and_cost(): void
    {
        $manager = User::factory()->staff(StaffRole::Manager)->create();
        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();

        $this->assertViolation('permission', fn () => $this->simple([], $editor));

        // Managers manage prices but cannot see or set cost price.
        $this->assertViolation('cost_price', fn () => $this->simple(['variant' => ['regular_price' => 1000, 'cost_price' => 500]], $manager));
        $product = $this->simple([], $manager);
        $this->service->updateVariant($product->variants()->first(), ['regular_price' => 130000], $manager);

        $this->service->updateVariant($product->variants()->first(), ['cost_price' => 70000], $this->owner);
        $this->assertSame(70000, $product->variants()->first()->cost_price);
    }

    public function test_price_and_stock_changes_are_audited(): void
    {
        $product = $this->simple();
        $variant = $product->variants()->first();

        $this->actingAs($this->owner);
        $this->service->updateVariant($variant, ['regular_price' => 150000, 'stock_status' => 'out_of_stock'], $this->owner);

        $log = Activity::query()->where('log_name', 'catalog')->where('event', 'updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($this->owner->id, $log->causer_id);
        $this->assertSame(120000, $log->properties['old']['regular_price']);
        $this->assertSame(150000, $log->properties['attributes']['regular_price']);
        $this->assertSame('out_of_stock', $log->properties['attributes']['stock_status']);
        $this->assertSame(StockStatus::OutOfStock, $variant->fresh()->stock_status);
    }

    public function test_type_cannot_change_and_categories_with_products_cannot_be_deleted(): void
    {
        $product = $this->simple();

        $this->assertViolation('type', fn () => $this->service->update($product, ['type' => 'variable'], $this->owner));

        $this->expectException(CategoryRuleViolation::class);
        app(CategoryService::class)->delete($this->category);
    }
}
