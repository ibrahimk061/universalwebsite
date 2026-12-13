<?php

namespace Tests\Feature\Admin;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CategoryAdminTest extends TestCase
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

    public function test_manager_can_create_a_sub_category_with_faq_and_seo(): void
    {
        $this->signIn(StaffRole::Manager);
        $baby = app(CategoryService::class)->create(['name' => 'Baby']);

        Livewire::test(CreateCategory::class)
            ->fillForm([
                'name' => 'Clothing',
                'slug' => 'clothing',
                'parent_id' => $baby->id,
                'faqs' => [['question' => 'Cotton?', 'answer_html' => '<p>Yes</p>', 'is_active' => true]],
                'seo' => ['meta_title' => 'Baby clothing'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $clothing = Category::query()->where('path', 'baby/clothing')->sole();
        $this->assertSame(2, $clothing->depth);
        $this->assertSame('Cotton?', $clothing->faqs()->value('question'));
        $this->assertSame('Baby clothing', $clothing->seo?->meta_title);
    }

    public function test_rule_violations_show_as_field_errors(): void
    {
        $this->signIn(StaffRole::Owner);

        Livewire::test(CreateCategory::class)
            ->fillForm(['name' => 'Cart', 'slug' => 'cart'])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        $this->assertSame(0, Category::query()->count());
    }

    public function test_content_editor_can_edit_seo_copy_but_not_structure(): void
    {
        $baby = app(CategoryService::class)->create(['name' => 'Baby']);
        $this->signIn(StaffRole::ContentEditor);

        $this->get(CategoryResource::getUrl('index'))->assertOk();
        $this->get(CategoryResource::getUrl('create'))->assertForbidden();

        Livewire::test(EditCategory::class, ['record' => $baby->getRouteKey()])
            ->assertFormFieldIsDisabled('slug')
            ->assertFormFieldIsDisabled('parent_id')
            ->fillForm(['intro_html' => '<p>Gentle products for babies</p>'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('<p>Gentle products for babies</p>', $baby->fresh()->intro_html);
    }

    public function test_content_editor_cannot_change_structure_even_if_disabled_fields_are_forged(): void
    {
        $baby = app(CategoryService::class)->create(['name' => 'Baby']);
        $this->signIn(StaffRole::ContentEditor);

        Livewire::test(EditCategory::class, ['record' => $baby->getRouteKey()])
            ->set('data.slug', 'hacked')
            ->set('data.is_active', false)
            ->call('save');

        $fresh = $baby->fresh();
        $this->assertSame('baby', $fresh->path);
        $this->assertTrue($fresh->is_active);
    }

    public function test_order_support_can_view_but_not_edit_categories(): void
    {
        $baby = app(CategoryService::class)->create(['name' => 'Baby']);
        $this->signIn(StaffRole::OrderSupport);

        $this->get(CategoryResource::getUrl('index'))->assertOk();
        $this->get(CategoryResource::getUrl('edit', ['record' => $baby]))->assertForbidden();
    }

    public function test_delete_action_respects_children_rule(): void
    {
        $service = app(CategoryService::class);
        $baby = $service->create(['name' => 'Baby']);
        $service->create(['name' => 'Clothing', 'parent_id' => $baby->id]);
        $this->signIn(StaffRole::Owner);

        Livewire::test(EditCategory::class, ['record' => $baby->getRouteKey()])
            ->callAction('delete')
            ->assertNotified();

        $this->assertTrue(Category::query()->whereKey($baby->id)->exists());
    }
}
