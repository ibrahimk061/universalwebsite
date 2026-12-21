<?php

namespace Tests\Feature\Appearance;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Appearance\Support\SafeUrl;
use App\Domain\Catalog\Services\CategoryService;
use App\Domain\Catalog\Services\ProductService;
use App\Domain\Identity\Enums\StaffRole;
use App\Filament\Pages\Appearance\MenusPage;
use App\Filament\Pages\Appearance\WidgetsPage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MenusWidgetsTest extends TestCase
{
    use RefreshDatabase;

    private AppearanceService $service;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(AppearanceService::class);
        $this->owner = User::factory()->staff(StaffRole::Owner)->create();
        Filament::setCurrentPanel('admin');
    }

    public function test_safe_url_rules(): void
    {
        foreach (['/offers/', 'https://example.com/a', 'http://example.com', 'mailto:hi@example.com', 'tel:+8801712345678', '#faq'] as $ok) {
            $this->assertTrue(SafeUrl::isValid($ok), $ok);
        }
        foreach (['javascript:alert(1)', 'JaVaScRiPt:alert(1)', '//evil.test', '/\\evil.test', 'data:text/html,x', 'ftp://x.test', '', '/a b', 'https://'] as $bad) {
            $this->assertFalse(SafeUrl::isValid($bad), $bad);
        }
    }

    public function test_menus_resolve_live_targets_and_drop_hidden_ones(): void
    {
        $categories = app(CategoryService::class);
        $baby = $categories->create(['name' => 'Baby']);
        $clothing = $categories->create(['name' => 'Clothing', 'parent_id' => $baby->id]);
        $hidden = $categories->create(['name' => 'Hidden', 'is_active' => false]);
        $product = app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'active', 'name' => 'Soft Blanket', 'product_code' => 'SB1',
            'category_ids' => [$baby->id], 'variant' => ['regular_price' => 50000],
        ], $this->owner);
        $draft = app(ProductService::class)->create([
            'type' => 'simple', 'status' => 'draft', 'name' => 'Secret', 'product_code' => 'SC1',
            'category_ids' => [$baby->id], 'variant' => ['regular_price' => 50000],
        ], $this->owner);

        $this->service->saveMenus([
            'primary' => ['active' => true, 'style' => 'mega', 'items' => [
                ['type' => 'category', 'target_id' => $baby->id, 'include_children' => true],
                ['type' => 'category', 'target_id' => $hidden->id],
                ['type' => 'product', 'target_id' => $product->id, 'label' => 'Best blanket'],
                ['type' => 'product', 'target_id' => $draft->id],
                ['type' => 'custom', 'label' => 'Offers', 'url' => '/offers/', 'new_tab' => false],
            ]],
            'footer_1' => ['active' => false, 'items' => [['type' => 'custom', 'label' => 'About', 'url' => '/about/']]],
        ], $this->owner);
        $this->service->publish($this->owner);

        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.menus.primary.style', 'mega')
            ->assertJsonCount(3, 'data.menus.primary.items')
            ->assertJsonPath('data.menus.primary.items.0.label', 'Baby')
            ->assertJsonPath('data.menus.primary.items.0.url', '/baby/')
            ->assertJsonPath('data.menus.primary.items.0.children.0.url', '/baby/clothing/')
            ->assertJsonPath('data.menus.primary.items.1.label', 'Best blanket')
            ->assertJsonPath('data.menus.primary.items.1.url', $product->url())
            ->assertJsonPath('data.menus.primary.items.2.url', '/offers/')
            ->assertJsonMissingPath('data.menus.footer_1');
        $this->assertSame('/baby/clothing/', $clothing->url());
    }

    public function test_menu_validation(): void
    {
        $level = fn (array $children = []) => ['type' => 'custom', 'label' => 'x', 'url' => '/x/', 'children' => $children];

        foreach ([
            ['primary' => ['items' => [['type' => 'custom', 'label' => 'Bad', 'url' => 'javascript:alert(1)']]]],
            ['primary' => ['items' => [['type' => 'custom', 'url' => '/x/']]]],
            ['primary' => ['items' => [['type' => 'category', 'target_id' => 999]]]],
            ['primary' => ['style' => 'rainbow', 'items' => []]],
            ['primary' => ['items' => [$level([$level([$level([$level()])])])]]], // 4 levels
        ] as $bad) {
            try {
                $this->service->saveMenus($bad, $this->owner);
                $this->fail('Should refuse '.json_encode($bad));
            } catch (AppearanceRuleViolation) {
            }
        }

        $this->service->saveMenus(['primary' => ['items' => [$level([$level([$level()])])]]], $this->owner);
        $this->assertCount(1, $this->service->draftData()['menus']['primary']['items']);
    }

    public function test_widgets_are_validated_and_sanitised(): void
    {
        $this->service->saveWidgets([
            'footer_1' => [
                ['type' => 'text', 'data' => ['title' => 'About us', 'html' => '<p>Hello<script>alert(1)</script></p>']],
                ['type' => 'payment_icons', 'data' => ['icons' => ['cod', 'bkash', 'fake']]],
                ['type' => 'contact', 'data' => ['phone' => '01712345678', 'email' => 'help@example.com']],
                ['type' => 'social', 'data' => ['x' => 'https://x.com/shop', 'look' => 'filled']],
                ['type' => 'app_links', 'data' => ['title' => 'Get the app', 'text' => '<b>Shop</b> faster', 'google_play' => 'https://play.google.com/store/apps/details?id=shop']],
            ],
        ], $this->owner);
        $this->service->publish($this->owner);

        $response = $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.widgets.footer_1.0.data.title', 'About us')
            ->assertJsonPath('data.widgets.footer_1.1.data.icons', ['cod', 'bkash'])
            ->assertJsonPath('data.widgets.footer_1.3.data.x', 'https://x.com/shop')
            ->assertJsonPath('data.widgets.footer_1.3.data.look', 'filled')
            ->assertJsonPath('data.widgets.footer_1.4.data.text', 'Shop faster')
            ->assertJsonPath('data.widgets.footer_1.4.data.app_store', null)
            ->assertJsonMissingPath('data.widgets.footer_2');
        $this->assertStringNotContainsString('script', (string) $response->json('data.widgets.footer_1.0.data.html'));

        foreach ([
            ['footer_1' => [['type' => 'links', 'data' => ['links' => [['label' => 'x', 'url' => 'javascript:1']]]]]],
            ['footer_1' => [['type' => 'social', 'data' => ['facebook' => 'http://facebook.com/x']]]],
            ['footer_1' => [['type' => 'contact', 'data' => ['email' => 'nope']]]],
            ['footer_1' => [['type' => 'html', 'data' => []]]],
            ['footer_1' => [['type' => 'app_links', 'data' => ['text' => 'No links']]]],
            ['footer_1' => [['type' => 'app_links', 'data' => ['app_store' => 'http://apps.apple.com/x']]]],
        ] as $bad) {
            try {
                $this->service->saveWidgets($bad, $this->owner);
                $this->fail('Should refuse '.json_encode($bad));
            } catch (AppearanceRuleViolation) {
            }
        }
    }

    public function test_admin_pages_save_drafts(): void
    {
        $editor = User::factory()->staff(StaffRole::ContentEditor)->create();
        $editor->forceFill(['app_authentication_secret' => 'JBSWY3DPEHPK3PXP'])->save();
        $this->actingAs($editor);

        $this->get(MenusPage::getUrl())->assertOk()->assertSee('Primary navigation');
        $this->get(WidgetsPage::getUrl())->assertOk()->assertSee('Footer column 1');

        Livewire::test(MenusPage::class)
            ->set('data.top_bar.active', true)
            ->set('data.top_bar.items', ['a' => ['type' => 'custom', 'label' => 'Track order', 'url' => '/track/', 'new_tab' => false, 'include_children' => false, 'children' => []]])
            ->call('save')->assertHasNoErrors();
        $this->assertSame('Track order', $this->service->draftData()['menus']['top_bar']['items'][0]['label']);

        Livewire::test(MenusPage::class)
            ->set('data.top_bar.items', ['a' => ['type' => 'custom', 'label' => 'Bad', 'url' => 'javascript:alert(1)', 'children' => []]])
            ->call('save')->assertNotified();
        $this->assertSame('/track/', $this->service->draftData()['menus']['top_bar']['items'][0]['url']);
    }
}
