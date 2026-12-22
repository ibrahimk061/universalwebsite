<?php

namespace Tests\Feature\Appearance;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Media\Models\Media;
use App\Domain\Reviews\Models\ProductReview;
use App\Filament\Pages\Appearance\BannersPage;
use App\Filament\Pages\Appearance\SectionsPage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class SectionsBannersTest extends TestCase
{
    use RefreshDatabase;

    private AppearanceService $service;

    private User $owner;

    private Category $baby;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(AppearanceService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        $this->baby = app(CategoryService::class)->create(['name' => 'Baby']);
        Filament::setCurrentPanel('admin');
    }

    private function image(): Media
    {
        $media = new Media;
        $media->forceFill([
            'disk' => 'public', 'path' => 'media/hero.jpg', 'original_name' => 'hero.jpg',
            'mime_type' => 'image/jpeg', 'size_bytes' => 1000, 'width' => 1600, 'height' => 600, 'alt_text' => 'Hero',
        ])->save();

        return $media;
    }

    private function product(string $code, array $overrides = []): int
    {
        return app(ProductService::class)->create(array_merge([
            'type' => 'simple', 'status' => 'active', 'name' => 'Item '.$code, 'product_code' => $code,
            'category_ids' => [$this->baby->id], 'variant' => ['regular_price' => 50000],
        ], $overrides), $this->owner)->id;
    }

    private function section(string $type, array $data): array
    {
        return ['type' => $type, 'data' => $data];
    }

    public function test_sections_publish_and_resolve_with_live_data(): void
    {
        $img = $this->image();
        $a = $this->product('A1');
        $b = $this->product('B1');
        $draftProduct = $this->product('D1', ['status' => 'draft']);
        $hidden = app(CategoryService::class)->create(['name' => 'Hidden', 'is_active' => false]);

        $this->service->saveSections([
            $this->section('hero_slider', ['slides' => [['image_media_id' => $img->id, 'heading' => 'Welcome', 'cta_label' => 'Shop', 'link' => '/baby/']]]),
            $this->section('product_grid', ['title' => 'Picked', 'source' => 'manual', 'product_ids' => [$b, $draftProduct, $a], 'limit' => 8]),
            $this->section('product_grid', ['source' => 'category', 'category_id' => $hidden->id, 'limit' => 8]),
            $this->section('category_showcase', ['category_ids' => [$this->baby->id, $hidden->id]]),
            $this->section('marquee', ['enabled' => false, 'messages' => ['Free gift']]),
            $this->section('faq', ['items' => [['question' => 'COD?', 'answer' => '<p>Yes<script>x</script></p>']]]),
        ], $this->owner);

        // Not live until published.
        $this->getJson('/api/v1/sections?page=home')->assertOk()->assertJsonCount(0, 'data');
        $this->service->publish($this->owner);

        $response = $this->getJson('/api/v1/sections?page=home')->assertOk()
            ->assertJsonCount(4, 'data') // hidden-category grid and disabled marquee are left out
            ->assertJsonPath('data.0.type', 'hero_slider')
            ->assertJsonPath('data.0.slides.0.image.width', 1600)
            ->assertJsonPath('data.0.slides.0.image.alt', 'Welcome')
            ->assertJsonPath('data.1.title', 'Picked')
            ->assertJsonCount(2, 'data.1.products')          // draft product dropped
            ->assertJsonPath('data.1.products.0.name', 'Item B1') // hand-picked order kept
            ->assertJsonCount(1, 'data.2.categories')
            ->assertJsonPath('data.2.categories.0.url', '/baby/');
        $this->assertStringNotContainsString('script', (string) $response->json('data.3.items.0.answer'));
        $this->assertTrue(Str::isUuid($response->json('data.0.id')));
        $this->getJson('/api/v1/sections?page=about')->assertNotFound();
    }

    public function test_schedule_controls_visibility(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->service->saveSections([
            $this->section('rich_text', ['html' => '<p>Now</p>', 'starts_at' => '2026-12-20 09:00:00', 'ends_at' => '2026-12-20 11:00:00']),
            $this->section('rich_text', ['html' => '<p>Later</p>', 'starts_at' => '2026-12-21 00:00:00']),
            $this->section('rich_text', ['html' => '<p>Over</p>', 'ends_at' => '2026-12-19 00:00:00']),
        ], $this->owner);
        $this->service->publish($this->owner);

        $this->getJson('/api/v1/sections')->assertJsonCount(1, 'data')->assertJsonPath('data.0.html', '<p>Now</p>');

        Carbon::setTestNow('2026-12-21 01:00:00');
        $this->getJson('/api/v1/sections')->assertJsonCount(1, 'data')->assertJsonPath('data.0.html', '<p>Later</p>');
        Carbon::setTestNow();
    }

    public function test_section_validation(): void
    {
        $img = $this->image()->id;
        foreach ([
            [$this->section('hero_slider', ['slides' => []])],
            [$this->section('hero_slider', ['slides' => [['image_media_id' => 999]]])],
            [$this->section('video', ['url' => 'https://evil.test/v'])],
            [$this->section('video', ['url' => 'http://youtube.com/watch?v=1'])],
            [$this->section('product_grid', ['source' => 'manual', 'product_ids' => [], 'limit' => 8])],
            [$this->section('product_grid', ['source' => 'latest', 'limit' => 100])],
            [$this->section('marquee', ['messages' => ['x'], 'link' => 'javascript:alert(1)'])],
            [$this->section('rich_text', ['html' => '<p>x</p>', 'starts_at' => '2026-12-20 10:00', 'ends_at' => '2026-12-20 09:00'])],
            [$this->section('testimonials', ['items' => [['name' => 'A']]])],
            [$this->section('brand_showcase', ['items' => []])],
            [$this->section('brand_showcase', ['items' => [['brand_id' => 999]]])],
            [$this->section('brand_showcase', ['items' => [['brand_id' => $this->brand('Dup')->id], ['brand_id' => Brand::query()->value('id')]]])],
            [$this->section('brand_showcase', ['items' => [['brand_id' => Brand::query()->value('id'), 'link' => 'javascript:alert(1)']]])],
            [$this->section('testimonials', ['variant' => 'marquee', 'items' => [['name' => 'A', 'quote' => 'Good']]])],
            [$this->section('category_tabs', ['category_ids' => [$this->baby->id]])],
            [$this->section('category_tabs', ['category_ids' => [$this->baby->id, 999]])],
            [$this->section('category_tabs', ['category_ids' => [$this->baby->id, $this->baby->id]])],
            [$this->section('category_tabs', ['category_ids' => [$this->baby->id, Category::query()->where('id', '!=', $this->baby->id)->value('id') ?? 998], 'limit' => 20])],
            [$this->section('category_showcase', ['variant' => 'spiral', 'category_ids' => [$this->baby->id]])],
            [$this->section('offer_banners', ['variant' => 'feature', 'items' => [['image_media_id' => $img, 'link' => '/a/'], ['image_media_id' => $img, 'link' => '/b/']]])],
            [$this->section('offer_banners', ['variant' => 'row', 'items' => [['image_media_id' => $img, 'link' => '/a/']]])],
            [$this->section('offer_banners', ['items' => [['image_media_id' => $img, 'link' => '/a/'], ['image_media_id' => $img]]])],
            [$this->section('offer_banners', ['items' => [['image_media_id' => $img, 'link' => '/a/'], ['image_media_id' => $img, 'link' => 'javascript:alert(1)']]])],
            [$this->section('deal_countdown', ['source' => 'manual', 'product_ids' => []])],
            [$this->section('deal_countdown', ['source' => 'sale', 'limit' => 50])],
            [$this->section('product_reviews', ['limit' => 2])],
            [$this->section('product_grid', ['source' => 'latest', 'banner' => ['heading' => 'Top picks', 'cta_label' => 'Shop'], 'limit' => 8])],
            [$this->section('product_grid', ['source' => 'latest', 'banner' => ['heading' => 'Top picks', 'tone' => 'neon'], 'limit' => 8])],
            [$this->section('promo_strip', ['highlight' => '25%'])],
            [$this->section('promo_strip', ['heading' => 'Sale', 'link' => 'javascript:alert(1)'])],
            [$this->section('product_reviews', ['variant' => 'masonry', 'limit' => 6])],
            [$this->section('nope', [])],
        ] as $bad) {
            try {
                $this->service->saveSections($bad, $this->owner);
                $this->fail('Should refuse '.json_encode($bad));
            } catch (AppearanceRuleViolation) {
            }
        }
        $this->service->saveSections([
            $this->section('video', ['url' => 'https://www.youtube.com/watch?v=abc']),
            $this->section('testimonials', ['variant' => 'quote', 'items' => [['name' => 'Rina', 'quote' => 'Soft and well made.']]]),
        ], $this->owner);
        $this->assertCount(2, $this->service->draftData()['sections']);
        $this->assertSame('quote', $this->service->draftData()['sections'][1]['data']['variant']);
    }

    private function brand(string $name, ?string $logo = 'brands/logo.png', bool $active = true): Brand
    {
        $brand = new Brand;
        $brand->forceFill(['name' => $name, 'slug' => Str::slug($name), 'logo_path' => $logo, 'is_active' => $active])->save();

        return $brand;
    }

    public function test_brand_logos_resolve_in_order_and_skip_brands_without_a_logo_or_inactive(): void
    {
        $a = $this->brand('Alpha');
        $b = $this->brand('Beta');
        $noLogo = $this->brand('Gamma', null);
        $inactive = $this->brand('Delta', 'brands/d.png', false);

        $this->service->saveSections([
            $this->section('brand_showcase', ['title' => 'Our brands', 'variant' => 'grid', 'items' => [
                ['brand_id' => $b->id, 'link' => '/baby/?brand=beta'],
                ['brand_id' => $noLogo->id],
                ['brand_id' => $inactive->id],
                ['brand_id' => $a->id],
            ]]),
            $this->section('brand_showcase', ['items' => [['brand_id' => $noLogo->id]]]),
        ], $this->owner);
        $this->service->publish($this->owner);

        $this->getJson('/api/v1/sections?page=home')->assertOk()
            ->assertJsonCount(1, 'data') // a section whose brands all lack a logo is left out
            ->assertJsonPath('data.0.type', 'brand_showcase')
            ->assertJsonPath('data.0.variant', 'grid')
            ->assertJsonCount(2, 'data.0.brands')
            ->assertJsonPath('data.0.brands.0.name', 'Beta')
            ->assertJsonPath('data.0.brands.0.link', '/baby/?brand=beta')
            ->assertJsonPath('data.0.brands.0.logo.alt', 'Beta')
            ->assertJsonPath('data.0.brands.1.name', 'Alpha')
            ->assertJsonPath('data.0.brands.1.link', null);
    }

    public function test_category_tabs_resolve_one_tab_per_visible_category_with_products(): void
    {
        $toys = app(CategoryService::class)->create(['name' => 'Toys']);
        $empty = app(CategoryService::class)->create(['name' => 'Empty']);
        $hidden = app(CategoryService::class)->create(['name' => 'Hidden', 'is_active' => false]);
        foreach (['A1', 'A2', 'A3', 'A4', 'A5'] as $code) {
            $this->product($code);
        }
        $this->product('T1', ['category_ids' => [$toys->id]]);
        $this->product('H1', ['category_ids' => [$hidden->id]]);
        $this->product('D1', ['category_ids' => [$toys->id], 'status' => 'draft']);

        $this->service->saveSections([
            $this->section('category_tabs', ['title' => 'Shop by category', 'variant' => 'carousel', 'limit' => 4,
                'category_ids' => [$toys->id, $empty->id, $hidden->id, $this->baby->id]]),
            $this->section('category_tabs', ['category_ids' => [$empty->id, $hidden->id]]),
            $this->section('category_showcase', ['variant' => 'mosaic', 'category_ids' => [$this->baby->id, $toys->id]]),
        ], $this->owner);
        $this->service->publish($this->owner);

        $this->getJson('/api/v1/sections?page=home')->assertOk()
            ->assertJsonCount(2, 'data') // the tabs section with nothing to show is left out
            ->assertJsonPath('data.0.type', 'category_tabs')
            ->assertJsonPath('data.0.variant', 'carousel')
            ->assertJsonCount(2, 'data.0.tabs')       // empty and hidden categories dropped, order kept
            ->assertJsonPath('data.0.tabs.0.name', 'Toys')
            ->assertJsonPath('data.0.tabs.0.url', '/toys/')
            ->assertJsonCount(1, 'data.0.tabs.0.products') // draft product not shown
            ->assertJsonPath('data.0.tabs.1.name', 'Baby')
            ->assertJsonCount(4, 'data.0.tabs.1.products') // per-tab limit
            ->assertJsonPath('data.1.variant', 'mosaic')
            ->assertJsonCount(2, 'data.1.categories');
    }

    public function test_offer_banners_resolve_in_each_layout(): void
    {
        $img = $this->image();
        $item = fn (?string $heading) => ['image_media_id' => $img->id, 'link' => '/offers/', 'heading' => $heading, 'text' => 'Up to 20% off', 'cta_label' => 'Shop now'];
        $this->service->saveSections([
            $this->section('offer_banners', ['variant' => 'feature', 'items' => [$item('Winter sale'), $item(null), $item(null)]]),
            $this->section('offer_banners', ['variant' => 'row', 'items' => [$item('A'), $item('B'), $item('C'), $item('D')]]),
            $this->section('offer_banners', ['variant' => 'wide-narrow', 'items' => [$item('A'), $item('B')]]),
        ], $this->owner);
        $this->service->publish($this->owner);

        $this->getJson('/api/v1/sections?page=home')->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.variant', 'feature')
            ->assertJsonCount(3, 'data.0.items')
            ->assertJsonPath('data.0.items.0.heading', 'Winter sale')
            ->assertJsonPath('data.0.items.0.image.alt', '')      // heading carries the meaning
            ->assertJsonPath('data.0.items.1.image.alt', 'Hero')  // no heading: media alt text
            ->assertJsonPath('data.0.items.0.cta_label', 'Shop now')
            ->assertJsonPath('data.0.items.0.link', '/offers/')
            ->assertJsonCount(4, 'data.1.items')
            ->assertJsonPath('data.2.variant', 'wide-narrow');
    }

    public function test_deal_countdown_shows_only_running_sales_with_a_real_end_soonest_first(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $sale = fn (?string $ends, ?string $starts = null) => ['variant' => ['regular_price' => 50000, 'sale_price' => 40000, 'sale_starts_at' => $starts, 'sale_ends_at' => $ends]];
        $later = $this->product('LATER', $sale('2026-12-23 00:00:00'));
        $sooner = $this->product('SOON', $sale('2026-12-21 00:00:00'));
        $openEnded = $this->product('OPEN', $sale(null));
        $this->product('PLAIN');
        $this->product('DRAFT', $sale('2026-12-21 00:00:00') + ['status' => 'draft']);
        $this->product('FUTURE', $sale('2026-12-28 00:00:00', '2026-12-25 00:00:00'));
        $this->product('ENDING', $sale('2026-12-20 12:00:00'));

        $this->service->saveSections([
            $this->section('deal_countdown', ['title' => 'Deals', 'source' => 'sale', 'limit' => 4]),
            $this->section('deal_countdown', ['source' => 'manual', 'product_ids' => [$openEnded, $later], 'limit' => 4]),
            $this->section('deal_countdown', ['source' => 'manual', 'product_ids' => [$openEnded], 'limit' => 4]),
        ], $this->owner);
        $this->service->publish($this->owner);

        $names = fn ($r, int $i) => array_column($r->json("data.{$i}.products"), 'name');
        $r = $this->getJson('/api/v1/sections?page=home')->assertOk()
            ->assertJsonCount(2, 'data') // hand-picked section with only an open-ended sale is left out
            ->assertJsonPath('data.0.type', 'deal_countdown')
            ->assertJsonPath('data.0.products.0.price.sale_ends_at', '2026-12-20T12:00:00Z');
        $this->assertSame(['Item ENDING', 'Item SOON', 'Item LATER'], $names($r, 0));
        $this->assertSame(['Item LATER'], $names($r, 1));

        // Once a sale ends it drops out (the scheduler revalidates the storefront then).
        Carbon::setTestNow('2026-12-20 12:00:00');
        $r = $this->getJson('/api/v1/sections?page=home')->assertOk();
        $this->assertSame(['Item SOON', 'Item LATER'], $names($r, 0));
        Carbon::setTestNow();
    }

    public function test_product_reviews_section_shows_only_approved_reviews_of_live_products_newest_first(): void
    {
        $this->service->saveSections([$this->section('product_reviews', ['title' => 'What parents say', 'variant' => 'carousel', 'limit' => 3])], $this->owner);
        $this->service->publish($this->owner);
        // Nothing approved yet: the section is left out rather than shown empty.
        $this->getJson('/api/v1/sections?page=home')->assertOk()->assertJsonCount(0, 'data');

        $live = $this->product('LIVE');
        $draft = $this->product('DRAFT', ['status' => 'draft']);
        $review = function (int $product, string $status, string $at, string $name) {
            $user = User::factory()->create(['name' => $name]);
            $r = ProductReview::forceCreate(['product_id' => $product, 'user_id' => $user->id, 'rating' => 5, 'title' => null, 'body' => 'Soft and well made.', 'status' => $status]);
            $r->forceFill(['created_at' => $at])->save();
        };
        $review($live, 'approved', '2026-12-01 10:00:00', 'Old Review');
        $review($live, 'approved', '2026-12-10 10:00:00', 'Rina Khatun');
        $review($live, 'pending', '2026-12-15 10:00:00', 'Pending Person');
        $review($live, 'rejected', '2026-12-15 10:00:00', 'Rejected Person');
        $review($draft, 'approved', '2026-12-16 10:00:00', 'Draft Product');

        $r = $this->getJson('/api/v1/sections?page=home')->assertOk()
            ->assertJsonPath('data.0.type', 'product_reviews')
            ->assertJsonPath('data.0.variant', 'carousel')
            ->assertJsonCount(2, 'data.0.reviews')
            ->assertJsonPath('data.0.reviews.0.author', 'Rina K.')
            ->assertJsonPath('data.0.reviews.0.verified_buyer', true)
            ->assertJsonPath('data.0.reviews.0.product.name', 'Item LIVE');
        $this->assertStringNotContainsString('Pending', $r->getContent());
        $this->assertStringNotContainsString('Draft Product', $r->getContent());
        $this->assertStringNotContainsString('user_id', $r->getContent());
    }

    public function test_product_grid_side_banner_and_promo_strip_resolve(): void
    {
        $img = $this->image()->id;
        $this->product('ONE');
        $this->service->saveSections([
            $this->section('product_grid', ['title' => 'New goods', 'variant' => 'panel', 'source' => 'latest', 'limit' => 4,
                'banner' => ['image_media_id' => $img, 'eyebrow' => 'New collection', 'heading' => 'Soft cotton', 'cta_label' => 'Shop now', 'link' => '/baby/', 'tone' => 'primary']]),
            $this->section('product_grid', ['variant' => 'bordered', 'source' => 'latest', 'limit' => 4, 'banner' => ['heading' => '', 'text' => 'ignored without heading or image']]),
            $this->section('promo_strip', ['variant' => 'dark', 'highlight' => '25%', 'highlight_note' => 'OFF', 'heading' => '<b>Winter</b> sale', 'cta_label' => 'Shop now', 'link' => '/offers/', 'image_media_id' => $img]),
        ], $this->owner);
        $this->service->publish($this->owner);

        $this->getJson('/api/v1/sections?page=home')->assertOk()
            ->assertJsonPath('data.0.variant', 'panel')
            ->assertJsonPath('data.0.banner.heading', 'Soft cotton')
            ->assertJsonPath('data.0.banner.tone', 'primary')
            ->assertJsonPath('data.0.banner.image.alt', '')
            ->assertJsonPath('data.0.products.0.name', 'Item ONE')
            ->assertJsonPath('data.0.products.0.rating', null)
            ->assertJsonPath('data.1.variant', 'bordered')
            ->assertJsonPath('data.1.banner', null)
            ->assertJsonPath('data.2.type', 'promo_strip')
            ->assertJsonPath('data.2.heading', 'Winter sale')
            ->assertJsonPath('data.2.highlight', '25%')
            ->assertJsonPath('data.2.image.alt', '');
    }

    public function test_banners_are_validated_scheduled_and_resolved(): void
    {
        $img = $this->image();
        Carbon::setTestNow('2026-12-20 10:00:00');
        $this->service->saveBanners([
            ['name' => 'Winter sale', 'kind' => 'popup', 'image_media_id' => $img->id, 'link' => '/sale/', 'frequency' => 'once_per_day'],
            ['name' => 'Free delivery', 'kind' => 'top_bar', 'text' => 'Free delivery over ৳2000', 'ends_at' => '2026-12-19 00:00:00'],
            ['name' => 'Off', 'kind' => 'top_bar', 'text' => 'Hidden', 'enabled' => false],
        ], $this->owner);
        $this->service->publish($this->owner);

        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonCount(1, 'data.banners')
            ->assertJsonPath('data.banners.0.kind', 'popup')
            ->assertJsonPath('data.banners.0.image.url', $img->url())
            ->assertJsonPath('data.banners.0.frequency', 'once_per_day');
        Carbon::setTestNow();

        foreach ([
            [['name' => 'x', 'kind' => 'popup']], // popup needs an image
            [['name' => 'x', 'kind' => 'top_bar']], // top bar needs text
            [['name' => 'x', 'kind' => 'top_bar', 'text' => 'y', 'link' => 'javascript:1']],
            [['name' => 'x', 'kind' => 'banner', 'text' => 'y']],
        ] as $bad) {
            try {
                $this->service->saveBanners($bad, $this->owner);
                $this->fail('Should refuse '.json_encode($bad));
            } catch (AppearanceRuleViolation) {
            }
        }
    }

    public function test_admin_pages_render_and_save(): void
    {
        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();
        $editor->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($editor);

        $this->get(SectionsPage::getUrl())->assertOk()->assertSee('Add a section');
        $this->get(BannersPage::getUrl())->assertOk()->assertSee('Add banner');

        $page = Livewire::test(SectionsPage::class)
            ->callAction(TestAction::make('addSection')->arguments(['type' => 'service_cards']), [
                'enabled' => true, 'visible_on' => 'all', 'variant' => 'default',
                'cards' => [['icon' => 'truck', 'title' => 'Fast delivery', 'text' => 'Across Bangladesh']],
            ])
            ->assertHasNoActionErrors();
        $sections = $this->service->draftData()['sections'];
        $this->assertSame('Fast delivery', $sections[0]['data']['cards'][0]['title']);
        $this->assertTrue(Str::isUuid($sections[0]['data']['id']));
        $id = $sections[0]['data']['id'];

        // Edit keeps the id; duplicate, move, hide and delete save straight to the draft.
        $page->callAction(TestAction::make('editSection')->arguments(['index' => 0]), ['title' => 'Why shop with us'])
            ->assertHasNoActionErrors()
            ->call('duplicateSection', 0)
            ->call('toggleSection', 1)
            ->call('moveSection', 1, -1)
            ->assertSee('Why shop with us')->assertSee('1 of 2 showing');
        $sections = $this->service->draftData()['sections'];
        $this->assertCount(2, $sections);
        $this->assertSame('Why shop with us', $sections[1]['data']['title']);
        $this->assertSame($id, $sections[1]['data']['id']);
        $this->assertFalse($sections[0]['data']['enabled']);
        $this->assertNotSame($id, $sections[0]['data']['id']);

        $page->callAction(TestAction::make('deleteSection')->arguments(['index' => 0]));
        $this->assertCount(1, $this->service->draftData()['sections']);
    }
}
