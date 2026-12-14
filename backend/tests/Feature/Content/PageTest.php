<?php

namespace Tests\Feature\Content;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Content\Enums\PageStatus;
use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Models\Page;
use App\Domain\Content\Services\PageService;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Routing\Models\Redirect;
use App\Domain\Routing\Models\Slug;
use App\Filament\Resources\ContentPages\ContentPageResource;
use App\Filament\Resources\ContentPages\Pages\CreateContentPage;
use App\Filament\Resources\ContentPages\Pages\EditContentPage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class PageTest extends TestCase
{
    use RefreshDatabase;

    private PageService $pages;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        config(['store.storefront_url' => 'https://shop.example']);
        $this->pages = app(PageService::class);
        Filament::setCurrentPanel('admin');
    }

    private function signIn(StaffRole $role): User
    {
        $user = User::factory()->staff($role)->create();
        $user->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($user);

        return $user;
    }

    private function published(string $title, array $extra = []): Page
    {
        return $this->pages->create(array_merge(['title' => $title, 'status' => 'published', 'body_html' => '<p>Text</p>'], $extra));
    }

    public function test_slug_shares_the_root_namespace_and_rename_leaves_a_301(): void
    {
        $page = $this->published('Delivery Policy');
        $this->assertSame('delivery-policy', $page->slug);
        $this->assertSame('page', Slug::query()->find('delivery-policy')?->sluggable_type);

        foreach (['cart', 'search', 'checkout'] as $reserved) {
            try {
                $this->pages->create(['title' => 'X', 'slug' => $reserved]);
                $this->fail("{$reserved} should be refused");
            } catch (PageRuleViolation $e) {
                $this->assertSame('slug', $e->field);
            }
        }

        app(CategoryService::class)->create(['name' => 'Baby']);
        try {
            $this->pages->create(['title' => 'Baby']);
            $this->fail('A top-level category already owns /baby/');
        } catch (PageRuleViolation $e) {
            $this->assertSame('slug', $e->field);
        }
        $this->assertSame(1, Page::query()->count());

        $updated = $this->pages->update($page, ['slug' => 'shipping-and-delivery']);
        $this->assertSame('shipping-and-delivery', $updated->slug);
        $this->assertNull(Slug::query()->find('delivery-policy'));
        $this->assertSame('shipping-and-delivery', Redirect::query()->where('from_path', 'delivery-policy')->value('to_path'));
        $this->getJson('/api/v1/resolve?path=/delivery-policy/')->assertOk()
            ->assertJsonPath('data.type', 'redirect')
            ->assertJsonPath('data.redirect_to', '/shipping-and-delivery/');
    }

    public function test_delete_frees_the_url_and_drops_redirects_to_it(): void
    {
        $page = $this->published('Return Policy');
        $page = $this->pages->update($page, ['slug' => 'returns']);
        $this->pages->delete($page);

        $this->assertNull(Slug::query()->find('returns'));
        $this->assertSame(0, Redirect::query()->count());
        $this->getJson('/api/v1/resolve?path=/return-policy/')->assertNotFound();
        $this->assertSame('returns', $this->published('Returns')->slug);
    }

    public function test_api_shows_published_pages_with_clean_html_faq_and_seo(): void
    {
        $page = $this->published('Privacy Policy', ['body_html' => '<p onclick="x()">We keep your data safe.</p><script>alert(1)</script>']);
        $page->faqs()->create(['question' => 'Do you sell data?', 'answer_html' => '<p>No.</p>']);
        $page->faqs()->create(['question' => 'Hidden', 'answer_html' => '<p>x</p>', 'is_active' => false]);
        $page->seo()->create(['meta_description' => 'How we handle your data.']);
        $this->pages->create(['title' => 'Terms', 'status' => 'draft']);

        $this->getJson('/api/v1/pages/privacy-policy')->assertOk()
            ->assertJsonPath('data.title', 'Privacy Policy')
            ->assertJsonPath('data.url', '/privacy-policy/')
            ->assertJsonPath('data.body_html', '<p>We keep your data safe.</p>')
            ->assertJsonPath('data.seo.title', 'Privacy Policy')
            ->assertJsonPath('data.seo.description', 'How we handle your data.')
            ->assertJsonPath('data.seo.canonical', 'https://shop.example/privacy-policy/')
            ->assertJsonCount(1, 'data.faqs')
            ->assertJsonPath('data.faqs.0.question', 'Do you sell data?');

        $this->getJson('/api/v1/pages/terms')->assertNotFound();
        $this->getJson('/api/v1/pages/nope')->assertNotFound();

        $this->getJson('/api/v1/resolve?path=/privacy-policy/')->assertOk()->assertJsonPath('data.type', 'page');
        $this->getJson('/api/v1/resolve?path=/terms/')->assertNotFound();

        $this->getJson('/api/v1/sitemap')->assertOk()
            ->assertJsonPath('data.pages', [['url' => '/privacy-policy/', 'updated_at' => $page->fresh()->updated_at->toIso8601String()]]);
    }

    public function test_noindex_pages_are_left_out_of_the_sitemap(): void
    {
        $this->published('Thank you')->seo()->create(['robots' => 'noindex,follow']);
        $this->getJson('/api/v1/sitemap')->assertJsonPath('data.pages', []);
    }

    public function test_menus_can_link_pages_and_drop_drafts(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $live = $this->published('Delivery Policy');
        $draft = $this->pages->create(['title' => 'Terms']);
        $service = app(AppearanceService::class);
        $service->saveMenus(['footer_1' => ['active' => true, 'items' => [
            ['type' => 'page', 'target_id' => $live->id],
            ['type' => 'page', 'target_id' => $draft->id, 'label' => 'Terms'],
        ]]], $owner);
        $service->publish($owner);

        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonCount(1, 'data.menus.footer_1.items')
            ->assertJsonPath('data.menus.footer_1.items.0.label', 'Delivery Policy')
            ->assertJsonPath('data.menus.footer_1.items.0.url', '/delivery-policy/');
    }

    public function test_content_editor_manages_pages_in_admin_and_changes_are_logged(): void
    {
        $this->signIn(StaffRole::ContentEditor);
        $this->get(ContentPageResource::getUrl('index'))->assertOk();

        Livewire::test(CreateContentPage::class)
            ->fillForm([
                'title' => 'Return Policy',
                'slug' => 'return-policy',
                'status' => 'published',
                'body_html' => '<p>Our rules</p>',
                'faqs' => [['question' => 'How long?', 'answer_html' => '<p>See above</p>', 'is_active' => true]],
                'seo' => ['meta_title' => 'Returns'],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $page = Page::query()->where('slug', 'return-policy')->sole();
        $this->assertSame(PageStatus::Published, $page->status);
        $this->assertSame('How long?', $page->faqs()->value('question'));
        $this->assertSame('Returns', $page->seo?->meta_title);

        Livewire::test(EditContentPage::class, ['record' => $page->getRouteKey()])
            ->fillForm(['status' => 'draft', 'slug' => 'returns'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame(PageStatus::Draft, $page->fresh()->status);
        $this->assertSame('returns', $page->fresh()->slug);

        Livewire::test(CreateContentPage::class)
            ->fillForm(['title' => 'Checkout', 'slug' => 'checkout', 'status' => 'draft'])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        $this->assertTrue(Activity::query()->where('log_name', 'content')->where('subject_id', $page->id)->exists());
    }

    public function test_order_support_staff_cannot_open_pages(): void
    {
        $this->signIn(StaffRole::OrderSupport);
        $this->get(ContentPageResource::getUrl('index'))->assertForbidden();
    }

    public function test_product_slug_blocks_page_slug(): void
    {
        $owner = User::factory()->staff(StaffRole::Owner)->create();
        $category = app(CategoryService::class)->create(['name' => 'Baby']);
        app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => 'About Us', 'product_code' => 'AU1',
            'category_ids' => [$category->id], 'variant' => ['regular_price' => 100],
        ], $owner);

        $this->expectException(PageRuleViolation::class);
        $this->pages->create(['title' => 'About us']);
    }
}
