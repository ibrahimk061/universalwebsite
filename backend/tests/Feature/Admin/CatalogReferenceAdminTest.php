<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Enums\AttributeDisplay;
use App\Domain\Catalog\Exceptions\CategoryRuleViolation;
use App\Domain\Catalog\Models\Attribute;
use App\Domain\Catalog\Models\AttributeSet;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Resources\Attributes\AttributeResource;
use App\Filament\Resources\Attributes\Pages\CreateAttribute;
use App\Filament\Resources\AttributeSets\AttributeSetResource;
use App\Filament\Resources\AttributeSets\Pages\CreateAttributeSet;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\Brands\Pages\ManageBrands;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CatalogReferenceAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    public function test_manager_can_create_a_brand_and_duplicate_slugs_are_rejected(): void
    {
        $this->signIn(StaffRole::Manager);

        Livewire::test(ManageBrands::class)
            ->callAction('create', ['name' => 'Little Star', 'slug' => 'little-star'])
            ->assertHasNoFormErrors();
        $this->assertTrue(Brand::query()->where('slug', 'little-star')->exists());

        Livewire::test(ManageBrands::class)
            ->callAction('create', ['name' => 'Little Star 2', 'slug' => 'little-star'])
            ->assertHasFormErrors(['slug' => 'unique']);
    }

    public function test_manager_can_create_a_variation_attribute_with_values(): void
    {
        $this->signIn(StaffRole::Manager);

        Livewire::test(CreateAttribute::class)
            ->fillForm([
                'name' => 'Colour',
                'slug' => 'colour',
                'display_type' => 'swatch',
                'is_variation' => true,
                'is_filterable' => true,
                'values' => [
                    ['label' => 'Pink', 'slug' => 'pink', 'swatch_hex' => '#ff99aa'],
                    ['label' => 'Blue', 'slug' => 'blue', 'swatch_hex' => '#3366FF'],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $colour = Attribute::query()->where('slug', 'colour')->sole();
        $this->assertSame(AttributeDisplay::Swatch, $colour->display_type);
        $this->assertTrue($colour->is_variation);
        $this->assertSame(['pink' => '#FF99AA', 'blue' => '#3366FF'], $colour->values->pluck('swatch_hex', 'slug')->all());
        $this->assertSame([1, 2], $colour->values->pluck('sort_order')->all());
    }

    public function test_value_slugs_must_be_distinct_within_an_attribute(): void
    {
        $this->signIn(StaffRole::Owner);

        Livewire::test(CreateAttribute::class)
            ->fillForm([
                'name' => 'Size',
                'slug' => 'size',
                'display_type' => 'select',
                'values' => [
                    ['label' => '0-3M', 'slug' => '0-3m'],
                    ['label' => '0–3 M', 'slug' => '0-3m'],
                ],
            ])
            ->call('create')
            ->assertHasErrors();

        $this->assertFalse(Attribute::query()->where('slug', 'size')->exists());
    }

    public function test_attribute_set_groups_attributes_and_a_category_can_use_it(): void
    {
        $this->signIn(StaffRole::Manager);
        $size = Attribute::query()->create(['name' => 'Size', 'slug' => 'size', 'is_variation' => true]);
        $material = Attribute::query()->create(['name' => 'Material', 'slug' => 'material']);

        Livewire::test(CreateAttributeSet::class)
            ->fillForm([
                'name' => 'Baby clothing',
                'slug' => 'baby-clothing',
                'items' => [
                    ['attribute_id' => $size->id, 'show_on_card' => true, 'show_in_specs' => true],
                    ['attribute_id' => $material->id, 'show_on_card' => false, 'show_in_specs' => true],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $set = AttributeSet::query()->where('slug', 'baby-clothing')->sole();
        $this->assertSame([$size->id, $material->id], $set->items->pluck('attribute_id')->all());

        $category = app(CategoryService::class)->create(['name' => 'Clothing']);
        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->fillForm(['attribute_set_id' => $set->id])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($set->id, $category->fresh()->attribute_set_id);
    }

    public function test_deleting_a_set_leaves_categories_without_one(): void
    {
        $set = AttributeSet::query()->create(['name' => 'Book', 'slug' => 'book']);
        $category = app(CategoryService::class)->create(['name' => 'Books', 'attribute_set_id' => $set->id]);

        $set->delete();

        $this->assertNull($category->fresh()->attribute_set_id);
    }

    public function test_order_support_can_view_but_not_change_catalog_reference_data(): void
    {
        $this->signIn(StaffRole::OrderSupport);
        $attribute = Attribute::query()->create(['name' => 'Size', 'slug' => 'size']);

        $this->get(BrandResource::getUrl('index'))->assertOk();
        $this->get(AttributeResource::getUrl('index'))->assertOk();
        $this->get(AttributeResource::getUrl('create'))->assertForbidden();
        $this->get(AttributeResource::getUrl('edit', ['record' => $attribute]))->assertForbidden();
        $this->get(AttributeSetResource::getUrl('create'))->assertForbidden();
        Livewire::test(ManageBrands::class)->assertActionHidden(TestAction::make('create'));
    }

    public function test_content_editor_can_view_but_not_create_attributes_or_brands(): void
    {
        $this->signIn(StaffRole::ContentEditor);

        $this->get(BrandResource::getUrl('index'))->assertOk();
        $this->get(AttributeResource::getUrl('create'))->assertForbidden();
        $this->get(AttributeSetResource::getUrl('create'))->assertForbidden();
    }

    public function test_owner_pages_render(): void
    {
        $this->signIn(StaffRole::Owner);
        $attribute = Attribute::query()->create(['name' => 'Size', 'slug' => 'size']);
        $set = AttributeSet::query()->create(['name' => 'Book', 'slug' => 'book']);

        foreach ([
            BrandResource::getUrl('index'),
            AttributeResource::getUrl('index'),
            AttributeResource::getUrl('create'),
            AttributeResource::getUrl('edit', ['record' => $attribute]),
            AttributeSetResource::getUrl('index'),
            AttributeSetResource::getUrl('create'),
            AttributeSetResource::getUrl('edit', ['record' => $set]),
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_category_rejects_an_unknown_attribute_set(): void
    {
        $this->expectException(CategoryRuleViolation::class);

        app(CategoryService::class)->create(['name' => 'Toys', 'attribute_set_id' => 999]);
        $this->assertSame(0, Category::query()->count());
    }
}
