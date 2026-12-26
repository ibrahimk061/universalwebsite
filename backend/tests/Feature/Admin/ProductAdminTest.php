<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\StockStatus;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Media\Models\Media;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ProductAdminTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->category = app(CategoryService::class)->create(['name' => 'Baby']);
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    public function test_owner_creates_a_simple_product_with_prices_in_taka(): void
    {
        $this->signIn(StaffRole::Owner);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'type' => 'simple',
                'status' => 'active',
                'name' => 'Cotton Romper',
                'slug' => 'cotton-romper',
                'product_code' => 'rmp-001',
                'category_ids' => [$this->category->id],
                'variant_regular_price' => '1,250.50',
                'variant_sale_price' => '999',
                'variant_cost_price' => '600',
                'key_features' => ['Soft cotton'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::query()->where('slug', 'cotton-romper')->sole();
        $variant = $product->variants()->sole();
        $this->assertSame(ProductStatus::Active, $product->status);
        $this->assertSame([125050, 99900, 60000], [$variant->regular_price, $variant->sale_price, $variant->cost_price]);
        $this->assertSame('RMP-001', $variant->sku);
        $this->assertSame(99900, $product->min_price);
    }

    public function test_rule_violations_land_on_the_right_field(): void
    {
        $this->signIn(StaffRole::Owner);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'type' => 'simple', 'status' => 'draft', 'name' => 'X', 'slug' => 'x-item', 'product_code' => 'X1',
                'variant_regular_price' => '100', 'variant_sale_price' => '150',
            ])
            ->call('create')
            ->assertHasFormErrors(['variant_sale_price']);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'type' => 'simple', 'status' => 'draft', 'name' => 'Baby', 'slug' => 'baby', 'product_code' => 'X2',
                'variant_regular_price' => '100',
            ])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        $this->assertSame(0, Product::query()->count());
    }

    public function test_manager_never_sees_cost_price(): void
    {
        $this->signIn(StaffRole::Manager);

        Livewire::test(CreateProduct::class)
            ->assertFormFieldIsHidden('variant_cost_price');
    }

    public function test_variants_can_be_generated_and_edited_from_the_product_page(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $size = Attribute::query()->create(['name' => 'Size', 'slug' => 'size', 'is_variation' => true]);
        $s = $size->values()->create(['label' => '0-3M', 'slug' => '0-3m']);
        $m = $size->values()->create(['label' => '3-6M', 'slug' => '3-6m']);
        $tee = app(ProductService::class)->create([
            'type' => 'variable', 'name' => 'Tee', 'product_code' => 'TEE', 'category_ids' => [$this->category->id],
        ], $owner);

        Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $tee, 'pageClass' => EditProduct::class])
            ->callAction(TestAction::make('generate')->table(), [
                'selection' => [$size->id => [$s->id, $m->id]],
                'regular_price' => '450',
            ])
            ->assertNotified();

        $this->assertSame(['TEE-0-3M', 'TEE-3-6M'], $tee->variants()->pluck('sku')->all());

        $variant = $tee->variants()->first();
        Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $tee, 'pageClass' => EditProduct::class])
            ->callAction(TestAction::make('edit')->table($variant), [
                'regular_price' => '500',
                'sale_price' => '',
                'stock_status' => 'out_of_stock',
            ])
            ->assertHasNoFormErrors();

        $variant->refresh();
        $this->assertSame(50000, $variant->regular_price);
        $this->assertSame(StockStatus::OutOfStock, $variant->stock_status);

        // The variants table sits inside the edit form (Product data → Variations), with the Google preview below.
        $this->get("/admin/products/{$tee->id}/edit")->assertOk()
            ->assertSee('Product data')->assertSee('TEE-0-3M')->assertSee('Generate variants')
            ->assertSee('Google preview', false);
    }

    public function test_edit_page_saves_general_fields_and_categories(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $other = app(CategoryService::class)->create(['name' => 'Toys']);
        $product = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Rattle', 'product_code' => 'RTL', 'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 30000],
        ], $owner);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertFormFieldIsDisabled('type')
            ->fillForm(['name' => 'Wooden Rattle', 'category_ids' => [$other->id], 'primary_category_id' => $other->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Wooden Rattle', $product->name);
        $this->assertSame($other->id, $product->primary_category_id);
        $this->assertSame([$other->id], $product->categories()->pluck('categories.id')->all());
    }

    public function test_images_are_added_from_the_media_library_picker(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $product = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Rattle', 'product_code' => 'RTL', 'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 30000],
        ], $owner);
        $media = collect(['main.jpg', 'a.jpg', 'b.jpg'])->map(fn ($name) => Media::query()->forceCreate([
            'disk' => 'public', 'path' => 'media/'.$name, 'original_name' => $name, 'mime_type' => 'image/jpeg',
            'size_bytes' => 1000, 'width' => 800, 'height' => 800,
        ]));

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['main_media_id' => $media[0]->id, 'main_alt_text' => 'Red rattle'])
            ->callAction(TestAction::make('add_images')->schemaComponent('gallery'), ['media_ids' => [$media[1]->id, $media[2]->id]])
            ->assertHasNoFormErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($media->pluck('id')->all(), $product->images()->orderBy('sort_order')->pluck('media_id')->all());
        $this->assertSame('Red rattle', $product->images()->orderBy('sort_order')->value('alt_text'));

        // Reopening shows the main image and the gallery separately.
        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->assertSchemaStateSet(['main_media_id' => $media[0]->id]);
    }

    public function test_specifications_are_saved_and_pasted_text_becomes_sections(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $product = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Towel', 'product_code' => 'TWL', 'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 30000],
        ], $owner);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['specification_groups' => [['title' => 'General', 'rows' => [['name' => 'Material', 'value' => 'Cotton']]]]])
            ->callAction(TestAction::make('paste_specifications')->schemaComponent('specifications'), ['text' => "Care\nWashing: Cold", 'mode' => 'append'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals([ // MySQL JSON may reorder object keys
            ['title' => 'General', 'rows' => [['name' => 'Material', 'value' => 'Cotton']]],
            ['title' => 'Care', 'rows' => [['name' => 'Washing', 'value' => 'Cold']]],
        ], $product->fresh()->specification_groups);
    }

    public function test_linked_products_tags_and_seo_fields_are_saved(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $make = fn (string $name, string $code) => app(ProductService::class)->create([
            'type' => 'simple', 'name' => $name, 'product_code' => $code, 'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 30000],
        ], $owner);
        $product = $make('Rattle', 'RTL');
        $bib = $make('Bib', 'BIB');
        $cap = $make('Cap', 'CAP');

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm([
                'links' => ['upsell' => [$cap->id], 'cross_sell' => [$bib->id], 'related' => [], 'fbt' => [$bib->id, $cap->id]],
                'tag_names' => ['Newborn', 'Gift idea', 'newborn'],
                'seo' => ['focus_keyphrase' => 'baby rattle', 'meta_keywords' => ['rattle', 'toy'], 'canonical_url' => 'https://example.com/rattle/'],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$bib->id, $cap->id], $product->linkedProducts(ProductLinkType::FrequentlyBoughtTogether)->pluck('products.id')->all());
        $this->assertSame([$cap->id], $product->linkedProducts(ProductLinkType::Upsell)->pluck('products.id')->all());
        $this->assertSame(['Gift idea', 'Newborn'], $product->tags()->pluck('name')->all());
        $this->assertSame(['rattle', 'toy'], $product->seo->meta_keywords);
        $this->assertSame('baby rattle', $product->seo->focus_keyphrase);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['links' => ['upsell' => [$product->id]]])
            ->call('save')
            ->assertHasFormErrors(['links.upsell']);
    }

    public function test_brand_and_category_can_be_created_from_the_product_page(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $product = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Rattle', 'product_code' => 'RTL', 'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 30000],
        ], $owner);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->callAction(TestAction::make('createOption')->schemaComponent('brand_id'), ['name' => 'Little Star'])
            ->assertHasNoFormErrors()
            ->callAction(TestAction::make('createOption')->schemaComponent('category_ids'), ['name' => 'Rattles', 'parent_id' => null])
            ->assertHasNoFormErrors();

        $this->assertTrue(Brand::query()->where('slug', 'little-star')->exists());
        $this->assertTrue(Category::query()->where('slug', 'rattles')->exists());
    }

    public function test_list_has_status_tabs_and_bulk_publish_skips_products_that_are_not_ready(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $ready = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Rattle', 'product_code' => 'RTL', 'category_ids' => [$this->category->id],
            'variant' => ['regular_price' => 30000],
        ], $owner);
        $noCategory = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Bib', 'product_code' => 'BIB', 'variant' => ['regular_price' => 10000],
        ], $owner);

        Livewire::test(ListProducts::class)
            ->assertCanSeeTableRecords([$ready, $noCategory])
            ->assertTableBulkActionVisible('bulk_publish')
            ->callTableBulkAction('bulk_publish', [$ready, $noCategory])
            ->assertNotified('1 product published')
            ->set('activeTab', 'active')
            ->assertCanSeeTableRecords([$ready])->assertCanNotSeeTableRecords([$noCategory]);

        $this->assertSame(ProductStatus::Draft, $noCategory->fresh()->status);
    }

    public function test_roles_without_catalog_manage_can_only_view(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $product = app(ProductService::class)->create([
            'type' => 'simple', 'name' => 'Rattle', 'product_code' => 'RTL', 'variant' => ['regular_price' => 30000],
        ], $owner);

        foreach ([StaffRole::OrderSupport, StaffRole::ContentEditor] as $role) {
            $this->signIn($role);
            $this->get(ProductResource::getUrl('index'))->assertOk();
            $this->get(ProductResource::getUrl('create'))->assertForbidden();
            $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertForbidden();
        }
    }

    public function test_pages_render_for_owner(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $product = app(ProductService::class)->create([
            'type' => 'bundle', 'name' => 'Gift', 'product_code' => 'GIFT', 'variant' => ['regular_price' => 30000],
        ], $owner);

        $this->get(ProductResource::getUrl('index'))->assertOk()->assertSee('Gift');
        $this->get(ProductResource::getUrl('create'))->assertOk();
        $this->get(ProductResource::getUrl('edit', ['record' => $product]))->assertOk();
    }
}
