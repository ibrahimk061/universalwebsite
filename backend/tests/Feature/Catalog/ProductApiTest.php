<?php

namespace Tests\Feature\Catalog;

use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Content\Services\PageService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Media\Services\MediaService;
use App\Domain\Settings\Exceptions\SettingsRuleViolation;
use App\Domain\Settings\Services\BusinessSettings;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    private ProductService $products;

    private User $owner;

    private Category $baby;

    private Category $clothing;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['store.storefront_url' => 'https://shop.example']);
        $this->products = app(ProductService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $categories = app(CategoryService::class);
        $this->baby = $categories->create(['name' => 'Baby']);
        $this->clothing = $categories->create(['name' => 'Clothing', 'parent_id' => $this->baby->id, 'show_price_table' => true]);
    }

    /** @param array<string, mixed> $overrides */
    private function simple(string $name, int $price, array $overrides = []): Product
    {
        return $this->products->create(array_merge([
            'type' => 'simple',
            'name' => $name,
            'product_code' => strtoupper(substr(md5($name), 0, 8)),
            'category_ids' => [$this->clothing->id],
            'status' => 'active',
            'variant' => ['regular_price' => $price],
        ], $overrides), $this->owner);
    }

    public function test_list_shows_published_products_with_card_shape_and_hides_cost(): void
    {
        $romper = $this->simple('Cotton Romper', 120000, ['variant' => ['regular_price' => 120000, 'sale_price' => 99000, 'cost_price' => 50000]]);
        $this->simple('Draft Bib', 30000, ['status' => 'draft']);

        $path = UploadedFile::fake()->image('r.jpg', 800, 800)->store('media/2026/12', 'public');
        $media = app(MediaService::class)->registerUpload($path, 'r.jpg', null, 'Pink cotton romper', null);
        $romper->images()->create(['media_id' => $media->id]);

        $response = $this->getJson('/api/v1/products')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.slug', 'cotton-romper')
            ->assertJsonPath('data.0.url', '/cotton-romper/')
            ->assertJsonPath('data.0.price.min.amount', 99000)
            ->assertJsonPath('data.0.price.min.formatted', '৳990')
            ->assertJsonPath('data.0.price.regular_min.amount', 120000)
            ->assertJsonPath('data.0.price.on_sale', true)
            ->assertJsonPath('data.0.availability', 'in_stock')
            ->assertJsonPath('data.0.image.alt', 'Pink cotton romper')
            ->assertJsonPath('data.0.image.width', 800)
            ->assertJsonPath('meta.total', 1);

        $this->assertStringNotContainsString('cost', $response->getContent());
        $this->assertStringNotContainsString('50000', $response->getContent());
    }

    public function test_filters_and_sorting(): void
    {
        $brand = Brand::query()->create(['name' => 'Little Star', 'slug' => 'little-star']);
        $size = Attribute::query()->create(['name' => 'Size', 'slug' => 'size', 'is_variation' => true, 'is_filterable' => true]);
        $s = $size->values()->create(['label' => '0-3M', 'slug' => '0-3m']);
        $m = $size->values()->create(['label' => '3-6M', 'slug' => '3-6m']);

        $cheap = $this->simple('Bib', 20000, ['brand_id' => $brand->id]);
        $this->simple('Blanket', 150000);
        $tee = $this->products->create(['type' => 'variable', 'name' => 'Tee', 'product_code' => 'TEE', 'category_ids' => [$this->clothing->id]], $this->owner);
        $this->products->generateVariants($tee, [$size->id => [$s->id]], 50000, $this->owner);
        $this->products->update($tee, ['status' => 'active'], $this->owner);
        $this->products->updateVariant($cheap->variants()->first(), ['stock_status' => 'out_of_stock'], $this->owner);

        $slugs = fn (string $query) => collect($this->getJson('/api/v1/products?'.$query)->assertOk()->json('data'))->pluck('slug')->all();

        $this->assertSame(['bib', 'tee', 'blanket'], $slugs('sort=price_asc'));
        $this->assertSame(['blanket', 'tee', 'bib'], $slugs('sort=price_desc'));
        $this->assertSame(['bib'], $slugs('brand=little-star'));
        $this->assertSame(['tee'], $slugs('attr[size]=0-3m'));
        $this->assertSame([], $slugs('attr[size]=3-6m'));
        $this->assertSame(['tee', 'blanket'], $slugs('sort=price_asc&in_stock=1'));
        $this->assertSame(['tee'], $slugs('price_min=30000&price_max=60000'));
        $this->assertSame(['bib', 'tee', 'blanket'], $slugs('sort=price_asc&category=baby'));
        $this->getJson('/api/v1/products?category=nope')->assertNotFound();
        $this->getJson('/api/v1/products?per_page=500')->assertUnprocessable();
        $this->getJson('/api/v1/products?sort=random')->assertUnprocessable();
    }

    public function test_product_page_has_variants_attributes_breadcrumb_and_seo(): void
    {
        $size = Attribute::query()->create(['name' => 'Size', 'slug' => 'size', 'is_variation' => true]);
        $s = $size->values()->create(['label' => '0-3M', 'slug' => '0-3m', 'sort_order' => 1]);
        $m = $size->values()->create(['label' => '3-6M', 'slug' => '3-6m', 'sort_order' => 2]);
        $material = Attribute::query()->create(['name' => 'Material', 'slug' => 'material']);
        $cotton = $material->values()->create(['label' => 'Cotton', 'slug' => 'cotton']);

        $tee = $this->products->create([
            'type' => 'variable', 'name' => 'Baby Tee', 'product_code' => 'TEE', 'category_ids' => [$this->clothing->id],
            'descriptive_value_ids' => [$cotton->id], 'short_description' => 'Soft tee',
        ], $this->owner);
        $this->products->generateVariants($tee, [$size->id => [$s->id, $m->id]], 50000, $this->owner);
        $this->products->update($tee, ['status' => 'active'], $this->owner);
        $hidden = $tee->variants()->where('sku', 'TEE-3-6M')->first();
        $this->products->updateVariant($hidden, ['is_active' => false, 'cost_price' => 20000], $this->owner);

        $response = $this->getJson('/api/v1/products/baby-tee')
            ->assertOk()
            ->assertJsonPath('data.breadcrumb', [
                ['name' => 'Baby', 'url' => '/baby/'],
                ['name' => 'Clothing', 'url' => '/baby/clothing/'],
                ['name' => 'Baby Tee', 'url' => '/baby-tee/'],
            ])
            ->assertJsonCount(1, 'data.variants')
            ->assertJsonPath('data.variants.0.sku', 'TEE-0-3M')
            ->assertJsonPath('data.variants.0.options', ['size' => '0-3m'])
            ->assertJsonPath('data.variants.0.price.amount', 50000)
            ->assertJsonPath('data.attributes.0.slug', 'size')
            ->assertJsonPath('data.attributes.0.values', [['slug' => '0-3m', 'label' => '0-3M']])
            ->assertJsonPath('data.specifications', [['name' => 'Material', 'value' => 'Cotton']])
            ->assertJsonPath('data.seo.canonical', 'https://shop.example/baby-tee/')
            ->assertJsonPath('data.seo.description', 'Soft tee')
            ->assertJsonPath('data.rating', null);

        $this->assertStringNotContainsString('cost_price', $response->getContent());
    }

    public function test_draft_archived_and_unknown_products_are_404(): void
    {
        $this->simple('Draft', 1000, ['status' => 'draft']);
        $archived = $this->simple('Old', 1000);
        $this->products->update($archived, ['status' => 'archived'], $this->owner);

        $this->getJson('/api/v1/products/draft')->assertNotFound();
        $this->getJson('/api/v1/products/old')->assertNotFound();
        $this->getJson('/api/v1/products/nothing')->assertNotFound();
    }

    public function test_bundle_page_lists_contents(): void
    {
        $romper = $this->simple('Romper', 1000);
        $this->products->create([
            'type' => 'bundle', 'name' => 'Gift Set', 'product_code' => 'GIFT', 'category_ids' => [$this->baby->id], 'status' => 'active',
            'variant' => ['regular_price' => 5000],
            'bundle_items' => [['component_variant_id' => $romper->variants()->value('id'), 'quantity' => 2]],
        ], $this->owner);

        $this->getJson('/api/v1/products/gift-set')
            ->assertOk()
            ->assertJsonPath('data.bundle_items', [['product_name' => 'Romper', 'variant_label' => null, 'quantity' => 2]]);
    }

    public function test_resolve_finds_products_and_their_old_slugs(): void
    {
        $romper = $this->simple('Romper', 1000);
        $this->products->update($romper, ['slug' => 'cotton-romper'], $this->owner);
        $this->simple('Hidden', 1000, ['status' => 'draft']);

        $this->getJson('/api/v1/resolve?path=/cotton-romper/')->assertOk()->assertJsonPath('data.type', 'product')->assertJsonPath('data.slug', 'cotton-romper');
        $this->getJson('/api/v1/resolve?path=/romper/')->assertOk()->assertJsonPath('data.redirect_to', '/cotton-romper/');
        $this->getJson('/api/v1/resolve?path=/hidden/')->assertNotFound();
    }

    public function test_category_page_includes_products_filters_and_live_price_table(): void
    {
        $brand = Brand::query()->create(['name' => 'Little Star', 'slug' => 'little-star']);
        $this->simple('Bib', 20000, ['brand_id' => $brand->id]);
        $blanket = $this->simple('Blanket', 150000);
        $this->products->updateVariant($blanket->variants()->first(), ['stock_status' => 'out_of_stock'], $this->owner);

        $this->getJson('/api/v1/categories/baby/clothing')
            ->assertOk()
            ->assertJsonCount(2, 'data.products')
            ->assertJsonPath('data.products_meta.total', 2)
            ->assertJsonPath('data.filters.brands', [['slug' => 'little-star', 'name' => 'Little Star']])
            ->assertJsonPath('data.filters.price', ['min' => 20000, 'max' => 150000])
            ->assertJsonPath('data.content.price_table.0.name', 'Bib')
            ->assertJsonPath('data.content.price_table.0.price.formatted', '৳200')
            ->assertJsonPath('data.content.price_table.1.availability', 'out_of_stock');

        // Parent category lists products of its sub-categories.
        $this->getJson('/api/v1/categories/baby')->assertOk()->assertJsonCount(2, 'data.products');
    }

    public function test_sitemap_lists_only_indexable_public_urls(): void
    {
        $romper = $this->simple('Sitemap Romper', 100000);
        $this->simple('Draft Thing', 100000, ['status' => 'draft']);
        $hiddenSeo = $this->simple('Private Gift', 100000);
        $hiddenSeo->seo()->create(['robots' => 'noindex,follow']);
        $hidden = app(CategoryService::class)->create(['name' => 'Hidden', 'is_active' => false]);

        $response = $this->getJson('/api/v1/sitemap')->assertOk()->assertHeader('Cache-Control', 'max-age=300, public');
        $products = collect($response->json('data.products'))->pluck('url');
        $categories = collect($response->json('data.categories'))->pluck('url');

        $this->assertSame(['/sitemap-romper/'], $products->all());
        $this->assertSame(['/baby/', '/baby/clothing/'], $categories->all());
        $this->assertNotContains($hidden->url(), $categories->all());
        $this->assertNotNull($response->json('data.products.0.updated_at'));
    }

    public function test_product_tabs_use_own_text_else_the_store_page_and_related_products_share_the_category(): void
    {
        $romper = $this->simple('Romper', 50000);
        $tee = $this->simple('Tee', 30000);
        $this->simple('Draft cap', 20000, ['status' => 'draft']);
        $this->getJson('/api/v1/products/romper')->assertOk()
            ->assertJsonPath('data.tabs.shipping_return', null)
            ->assertJsonPath('data.tabs.warranty', null)
            ->assertJsonCount(1, 'data.related')
            ->assertJsonPath('data.related.0.name', 'Tee');

        $pages = app(PageService::class);
        $shipping = $pages->create(['title' => 'Shipping and returns', 'body_html' => '<p>Store-wide delivery text.</p><script>x</script>', 'status' => 'published']);
        $draft = $pages->create(['title' => 'Warranty draft', 'body_html' => '<p>Not live yet.</p>', 'status' => 'draft']);
        $settings = app(BusinessSettings::class);
        $settings->save([BusinessSettings::PRODUCT_SHIPPING_PAGE => $shipping->id, BusinessSettings::PRODUCT_WARRANTY_PAGE => $draft->id], $this->owner);
        try {
            $settings->save([BusinessSettings::PRODUCT_SHIPPING_PAGE => 999999], $this->owner);
            $this->fail('Unknown page must be refused');
        } catch (SettingsRuleViolation) {
        }

        $tee->forceFill(['warranty_html' => '<p>6 months supplier warranty.</p>'])->save();
        $this->getJson('/api/v1/products/romper')->assertOk()
            ->assertJsonPath('data.tabs.shipping_return.html', '<p>Store-wide delivery text.</p>')
            ->assertJsonPath('data.tabs.shipping_return.page_url', '/shipping-and-returns/')
            ->assertJsonPath('data.tabs.warranty', null); // a draft page is never shown
        $this->getJson('/api/v1/products/tee')->assertOk()
            ->assertJsonPath('data.tabs.warranty.html', '<p>6 months supplier warranty.</p>')
            ->assertJsonPath('data.tabs.warranty.page_url', null);
        $this->assertNotNull($romper->id);
    }

    public function test_staff_chosen_links_replace_category_related_and_hide_unpublished_products(): void
    {
        $romper = $this->simple('Romper', 100000);
        $bib = $this->simple('Bib', 20000);
        $cap = $this->simple('Cap', 30000);
        $draft = $this->simple('Draft Sock', 10000, ['status' => 'draft']);
        $this->products->update($romper, [
            'links' => ['upsell' => [$cap->id, $draft->id], 'related' => [$cap->id], 'fbt' => [$bib->id, $cap->id]],
        ], $this->owner);
        $romper->seo()->create(['canonical_url' => 'https://shop.example/rompers/', 'meta_keywords' => ['romper']]);

        $this->getJson('/api/v1/products/romper')->assertOk()
            ->assertJsonPath('data.upsells.*.name', ['Cap'])
            ->assertJsonPath('data.related.*.name', ['Cap'])
            ->assertJsonPath('data.frequently_bought_together.*.name', ['Bib', 'Cap'])
            ->assertJsonPath('data.seo.canonical', 'https://shop.example/rompers/')
            ->assertJsonPath('data.seo.keywords', ['romper']);

        // No manual related: falls back to the same category.
        $this->getJson('/api/v1/products/bib')->assertOk()
            ->assertJsonPath('data.upsells', [])
            ->assertJsonPath('data.seo.canonical', 'https://shop.example/bib/')
            ->assertJsonCount(2, 'data.related');
    }
}
