<?php

namespace Tests\Feature\Media;

use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Media\Exceptions\MediaRuleViolation;
use App\Domain\Media\Models\Media;
use App\Domain\Media\Models\MediaFolder;
use App\Domain\Media\Services\MediaService;
use App\Filament\Resources\Media\MediaResource;
use App\Filament\Resources\Media\Pages\ListMedia;
use App\Filament\Resources\MediaFolders\MediaFolderResource;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class MediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    private MediaService $media;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(RolesAndPermissionsSeeder::class);
        Filament::setCurrentPanel('admin');
        $this->media = app(MediaService::class);
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    private function storedImage(string $name = 'romper.jpg', int $w = 800, int $h = 600): string
    {
        return UploadedFile::fake()->image($name, $w, $h)->store('media/2026/12', 'public');
    }

    public function test_folders_nest_and_paths_follow_renames(): void
    {
        $products = $this->media->createFolder('Products', null);
        $baby = $this->media->createFolder('Baby clothing', $products->id);
        $this->assertSame('Products / Baby clothing', $baby->path);

        $this->media->renameFolder($products, 'Catalog');
        $this->assertSame('Catalog / Baby clothing', $baby->fresh()->path);
    }

    public function test_folder_rules(): void
    {
        $a = $this->media->createFolder('A', null);
        $b = $this->media->createFolder('B', $a->id);
        $c = $this->media->createFolder('C', $b->id);
        $d = $this->media->createFolder('D', $c->id);

        foreach ([
            fn () => $this->media->createFolder('E', $d->id),       // 5th level
            fn () => $this->media->createFolder('B', $a->id),       // duplicate name
            fn () => $this->media->createFolder('x/y', null),       // slash
            fn () => $this->media->deleteFolder($a),                // not empty
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected MediaRuleViolation');
            } catch (MediaRuleViolation) {
                $this->addToAssertionCount(1);
            }
        }

        $this->media->deleteFolder($d);
        $this->assertFalse(MediaFolder::query()->whereKey($d->id)->exists());
    }

    public function test_upload_records_dimensions_and_rejects_non_images(): void
    {
        $folder = $this->media->createFolder('Products', null);
        $item = $this->media->registerUpload($this->storedImage(), 'Romper.JPG', $folder->id, 'Pink romper', null);

        $this->assertSame([800, 600, 'image/jpeg', 'Pink romper'], [$item->width, $item->height, $item->mime_type, $item->alt_text]);

        $fake = UploadedFile::fake()->createWithContent('evil.jpg', '<?php echo 1;')->store('media/2026/12', 'public');
        $this->expectException(MediaRuleViolation::class);
        try {
            $this->media->registerUpload($fake, 'evil.jpg', null, null, null);
        } finally {
            Storage::disk('public')->assertMissing($fake);
        }
    }

    public function test_image_used_by_a_product_cannot_be_deleted(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $item = $this->media->registerUpload($this->storedImage(), 'a.jpg', null, null, null);
        $product = app(ProductService::class)->create(['type' => 'simple', 'name' => 'Romper', 'product_code' => 'R1', 'variant' => ['regular_price' => 1000]], $owner);
        $product->images()->create(['media_id' => $item->id]);

        try {
            $this->media->delete($item);
            $this->fail('Expected MediaRuleViolation');
        } catch (MediaRuleViolation) {
            Storage::disk('public')->assertExists($item->path);
        }

        $product->images()->delete();
        $this->media->delete($item);
        $this->assertFalse(Media::query()->whereKey($item->id)->exists());
        Storage::disk('public')->assertMissing($item->path);
    }

    public function test_staff_upload_several_images_into_a_folder(): void
    {
        $editor = $this->signIn(StaffRole::ContentEditor);
        $folder = $this->media->createFolder('Banners', null);

        Livewire::test(ListMedia::class)
            ->callAction('upload', [
                'folder_id' => $folder->id,
                'files' => [UploadedFile::fake()->image('one.png', 1200, 400), UploadedFile::fake()->image('two.webp', 600, 600)],
                'alt_text' => 'Winter sale',
            ])
            ->assertNotified();

        $this->assertSame(2, $folder->media()->count());
        $this->assertSame($editor->id, Media::query()->value('uploaded_by'));
        $this->assertSame(['Winter sale'], Media::query()->distinct()->pluck('alt_text')->all());
    }

    public function test_product_picks_images_from_the_library(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $folder = $this->media->createFolder('Products', null);
        $item = $this->media->registerUpload($this->storedImage(), 'romper.jpg', $folder->id, 'Pink romper', $owner);
        $product = app(ProductService::class)->create(['type' => 'simple', 'name' => 'Romper', 'product_code' => 'R1', 'variant' => ['regular_price' => 1000]], $owner);

        Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
            ->fillForm(['main_media_id' => $item->id, 'main_alt_text' => ''])
            ->call('save')
            ->assertHasNoFormErrors();

        $image = $product->images()->with('media')->sole();
        $this->assertSame($item->id, $image->media_id);
        $this->assertSame('Pink romper', $image->altText('Romper'));
    }

    public function test_access_by_role(): void
    {
        $this->signIn(StaffRole::OrderSupport);
        $this->get(MediaResource::getUrl('index'))->assertOk();
        Livewire::test(ListMedia::class)->assertActionHidden('upload');

        $this->signIn(StaffRole::Owner);
        $this->get(MediaFolderResource::getUrl('index'))->assertOk();
    }

    public function test_library_page_has_folder_panel_filter_and_bulk_move(): void
    {
        $owner = $this->signIn(StaffRole::Owner);
        $banners = $this->media->createFolder('Banners', null);
        $products = $this->media->createFolder('Products', null);
        $a = $this->media->registerUpload($this->storedImage(), 'a.jpg', $banners->id, null, $owner);
        $b = $this->media->registerUpload($this->storedImage(), 'b.jpg', null, null, $owner);

        $page = Livewire::test(ListMedia::class)
            ->assertSee('Folders')->assertSee('Banners')
            ->call('selectFolder', (string) $banners->id)
            ->assertCanSeeTableRecords([$a])->assertCanNotSeeTableRecords([$b])
            ->call('selectFolder', 'none')
            ->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a]);

        $page->call('selectFolder', 'all')
            ->callTableBulkAction('move', [$a, $b], ['folder_id' => $products->id])
            ->assertNotified();
        $this->assertSame(2, $products->media()->count());

        $page->callAction(TestAction::make('newFolder'), ['name' => 'Blog', 'parent_id' => null])->assertNotified();
        $blog = MediaFolder::query()->where('name', 'Blog')->sole();
        $page->assertSet('folder', (string) $blog->id)
            ->callAction(TestAction::make('renameFolder')->arguments(['folder' => $blog->id]), ['name' => 'Journal'])
            ->callAction(TestAction::make('deleteFolder')->arguments(['folder' => $banners->id]));
        $this->assertSame('Journal', $blog->fresh()->name);
        $this->assertFalse(MediaFolder::query()->whereKey($banners->id)->exists());

        // A folder that still has files is refused.
        $page->callAction(TestAction::make('deleteFolder')->arguments(['folder' => $products->id]));
        $this->assertTrue(MediaFolder::query()->whereKey($products->id)->exists());
    }
}
