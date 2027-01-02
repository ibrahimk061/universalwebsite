<?php

namespace Tests\Feature\Admin;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Services\MediaService;
use App\Filament\Pages\Appearance\DesignPage;
use App\Filament\Pages\Appearance\SectionsPage;
use App\Filament\Resources\Brands\Pages\ManageBrands;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Support\AdminTheme;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Every admin image field picks from the media library. */
class MediaPickerAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $user = User::factory()->staff(StaffRole::Owner)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);
    }

    private function media(string $name): Media
    {
        return Media::query()->forceCreate([
            'disk' => 'public', 'path' => 'media/'.$name, 'original_name' => $name, 'mime_type' => 'image/jpeg',
            'size_bytes' => 1000, 'width' => 800, 'height' => 800,
        ]);
    }

    public function test_category_image_is_picked_from_the_library_and_stored_as_its_path(): void
    {
        $category = app(CategoryService::class)->create(['name' => 'Baby']);
        $media = $this->media('baby.jpg');

        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->assertSee('Choose from media library')
            ->fillForm(['image_path' => $media->id])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('media/baby.jpg', $category->fresh()->image_path);

        // Reopening shows the same library item, and saving keeps it.
        Livewire::test(EditCategory::class, ['record' => $category->getRouteKey()])
            ->assertSchemaStateSet(['image_path' => $media->id])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('media/baby.jpg', $category->fresh()->image_path);

        $this->expectException(MediaRuleViolation::class);
        app(MediaService::class)->delete($media);
    }

    public function test_brand_logo_is_picked_from_the_library(): void
    {
        $media = $this->media('logo.png');

        Livewire::test(ManageBrands::class)
            ->callAction('create', ['name' => 'Little Star', 'slug' => 'little-star', 'logo_path' => $media->id])
            ->assertHasNoFormErrors();

        $this->assertSame('media/logo.png', Brand::query()->where('slug', 'little-star')->value('logo_path'));
    }

    public function test_appearance_images_store_the_media_id(): void
    {
        $logo = $this->media('logo.png');
        $slide = $this->media('slide.jpg');

        Livewire::test(DesignPage::class)->set('data.logo_media_id', $logo->id)->call('save')->assertHasNoErrors();
        $this->assertSame($logo->id, app(AppearanceService::class)->draftData()['design']['logo_media_id']);

        Livewire::test(SectionsPage::class)
            ->callAction(TestAction::make('addSection')->arguments(['type' => 'hero_slider']), [
                'enabled' => true, 'visible_on' => 'all', 'variant' => 'default',
                'slides' => [['image_media_id' => $slide->id, 'heading' => 'New in']],
                'tiles' => [],
            ])
            ->assertHasNoActionErrors();
        $sections = app(AppearanceService::class)->draftData()['sections'];
        $this->assertSame($slide->id, $sections[0]['data']['slides'][0]['image_media_id']);
    }

    public function test_pages_with_pickers_render(): void
    {
        $this->get(DesignPage::getUrl())->assertOk()->assertSee('Choose from media library');
        $this->get(SectionsPage::getUrl())->assertOk();
    }

    public function test_dark_mode_logo_reaches_the_store_and_the_admin_shows_the_store_logo(): void
    {
        $logo = $this->media('logo.png');
        $dark = $this->media('logo-dark.png');

        Livewire::test(DesignPage::class)
            ->set('data.logo_media_id', $logo->id)->set('data.dark_logo_media_id', $dark->id)
            ->call('save')->assertHasNoErrors();
        $service = app(AppearanceService::class);
        $service->publish(auth()->user());

        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.design.logo.url', $logo->url())
            ->assertJsonPath('data.design.logo_dark.url', $dark->url());
        $this->assertSame($logo->url(), AdminTheme::logoUrl());
        $this->assertSame($dark->url(), AdminTheme::logoUrl(dark: true));
        $this->get('/admin')->assertOk()->assertSee($logo->url(), false);
    }
}
