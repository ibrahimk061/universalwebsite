<?php

namespace Tests\Feature\Appearance;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Appearance\Models\AppearanceVersion;
use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Appearance\Services\ThemeRegistry;
use App\Domain\Appearance\Support\Contrast;
use App\Domain\Appearance\Support\CustomCss;
use App\Domain\Identity\Enums\StaffRole;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class AppearanceServiceTest extends TestCase
{
    use RefreshDatabase;

    private AppearanceService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->service = app(AppearanceService::class);
    }

    private function staff(StaffRole $role): User
    {
        return User::factory()->staff($role)->create();
    }

    /** @return array<string, mixed> */
    private function designInput(array $colors = []): array
    {
        $design = $this->service->draftData()['design'];
        $design['colors'] = array_replace($design['colors'], $colors);

        return $design;
    }

    public function test_baby_theme_defaults_pass_wcag_aa(): void
    {
        $baby = app(ThemeRegistry::class)->find('baby');
        $this->assertNotNull($baby);
        $this->assertSame([], AppearanceService::contrastIssues($baby['default_design']['colors']));
        $this->assertSame(21.0, Contrast::ratio('#000000', '#FFFFFF'));
    }

    /**
     * Every installed theme (docs/THEME_SYSTEM.md §1) must ship accessible colours and only
     * fonts and styles the storefront can render.
     */
    public function test_every_installed_theme_is_valid_and_accessible(): void
    {
        // Variants the shared storefront components implement.
        $supported = [
            'header_styles' => ['classic', 'centered-logo', 'inline'],
            'menu_styles' => ['dropdown', 'mega', 'drawer'],
            'product_card_styles' => ['soft', 'compact', 'centered'],
            'footer_styles' => ['columns', 'minimal', 'brand', 'centered'],
        ];
        $defaults = ['header_styles' => 'header_style', 'menu_styles' => 'menu_style',
            'product_card_styles' => 'product_card_style', 'footer_styles' => 'footer_style'];

        $themes = app(ThemeRegistry::class)->all();
        $this->assertArrayHasKey('baby', $themes);
        foreach (['electronics', 'clothing', 'books', 'gadgets', 'organic-food', 'cosmetics'] as $id) {
            $this->assertArrayHasKey($id, $themes);
        }

        foreach ($themes as $id => $theme) {
            $design = $theme['default_design'];
            $this->assertSame([], AppearanceService::contrastIssues($design['colors']), "Theme {$id} colours");
            foreach (['heading', 'body'] as $slot) {
                $this->assertArrayHasKey($design['fonts'][$slot], ThemeRegistry::FONTS, "Theme {$id} {$slot} font");
            }
            $this->assertArrayHasKey($design['radius'], ThemeRegistry::RADII, "Theme {$id} radius");
            $this->assertArrayHasKey($design['button_style'], ThemeRegistry::BUTTON_STYLES, "Theme {$id} button");
            foreach ($supported as $key => $allowed) {
                $this->assertNotEmpty($theme[$key], "Theme {$id} {$key}");
                $this->assertSame([], array_values(array_diff($theme[$key], $allowed)), "Theme {$id} {$key} not implemented by the storefront");
                $this->assertContains($design[$defaults[$key]], $theme[$key], "Theme {$id} default {$defaults[$key]}");
            }
        }
    }

    public function test_switching_to_electronics_with_its_preset_publishes_its_look_and_keeps_a_backup(): void
    {
        $manager = $this->staff(StaffRole::Manager);

        $this->service->activateTheme('electronics', true, $manager);
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.theme', 'baby');

        $this->service->publish($manager, 'Electronics');
        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.theme', 'electronics')
            ->assertJsonPath('data.design.colors.primary', '#1D4ED8')
            ->assertJsonPath('data.design.fonts.heading', 'Inter')
            ->assertJsonPath('data.design.product_card_style', 'compact');
        $this->assertTrue(AppearanceVersion::query()->where('status', AppearanceVersion::BACKUP)->exists());
    }

    public function test_fresh_install_serves_theme_defaults_without_a_published_version(): void
    {
        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.theme', 'baby')
            ->assertJsonPath('data.version', null)
            ->assertJsonPath('data.design.colors.primary', '#B83E70')
            ->assertHeader('Cache-Control', 'max-age=60, public');
    }

    public function test_draft_changes_are_invisible_until_published_and_logged(): void
    {
        $editor = $this->staff(StaffRole::ContentEditor);
        $manager = $this->staff(StaffRole::Manager);

        $warnings = $this->service->saveDesign($this->designInput(['primary' => '#ffb6c1']), $editor);
        $this->assertNotEmpty($warnings, 'Light pink with white button text must be flagged');
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.design.colors.primary', '#B83E70');
        $this->assertTrue($this->service->hasUnpublishedChanges());

        // Content editors draft; only publishers publish.
        try {
            $this->service->publish($editor);
            $this->fail('Content editor must not publish');
        } catch (AuthorizationException) {
        }

        $version = $this->service->publish($manager, 'Pink test');
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.design.colors.primary', '#FFB6C1')
            ->assertJsonPath('data.version.id', $version->id);
        $this->assertFalse($this->service->hasUnpublishedChanges());
        $this->assertSame(2, Activity::query()->where('log_name', 'appearance')->count());
    }

    public function test_preview_token_shows_the_draft_and_expires(): void
    {
        $editor = $this->staff(StaffRole::ContentEditor);
        $this->service->saveDesign($this->designInput(['accent' => '#FFE08A']), $editor);
        $token = $this->service->previewToken($editor);

        $this->getJson('/api/v1/appearance?preview='.$token)->assertOk()
            ->assertJsonPath('data.preview', true)
            ->assertJsonPath('data.design.colors.accent', '#FFE08A')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/appearance?preview=bad')->assertForbidden();

        $expired = $this->service->previewToken($editor, time() - AppearanceService::PREVIEW_TTL_SECONDS - 10);
        $this->assertFalse($this->service->verifyPreviewToken($expired));
        // Change the last character (to something it is not already) to tamper with the signature.
        $this->assertFalse($this->service->verifyPreviewToken(substr($token, 0, -1).(str_ends_with($token, '0') ? '1' : '0')));
    }

    public function test_publish_asks_the_storefront_to_revalidate_with_the_secret(): void
    {
        Http::fake();
        config(['store.revalidate_url' => 'https://shop.test/api/revalidate', 'store.storefront_secret' => str_repeat('k', 32)]);
        $this->service->publish($this->staff(StaffRole::Manager));

        Http::assertSent(fn (HttpRequest $r) => $r->url() === 'https://shop.test/api/revalidate'
            && $r->header('X-Revalidate-Secret') === [str_repeat('k', 32)] && $r['tags'] === ['appearance']);
    }

    public function test_storefront_server_reads_the_draft_only_with_the_shared_secret(): void
    {
        $secret = str_repeat('s', 40);
        config(['store.storefront_secret' => $secret]);
        $this->service->saveDesign($this->designInput(['accent' => '#FFE08A']), $this->staff(StaffRole::ContentEditor));

        $this->getJson('/api/v1/sections', ['X-Storefront-Preview' => '1', 'X-Storefront-Secret' => $secret])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/appearance', ['X-Storefront-Preview' => '1', 'X-Storefront-Secret' => $secret])->assertOk()
            ->assertJsonPath('data.preview', true)
            ->assertJsonPath('data.design.colors.accent', '#FFE08A');
        // Wrong secret, missing preview flag: the published look.
        $this->getJson('/api/v1/appearance', ['X-Storefront-Preview' => '1', 'X-Storefront-Secret' => 'nope'])
            ->assertJsonPath('data.preview', false);
        $this->getJson('/api/v1/appearance', ['X-Storefront-Secret' => $secret])->assertJsonPath('data.preview', false);
        // A short secret is treated as unset, so it never unlocks the draft.
        config(['store.storefront_secret' => 'short']);
        $this->getJson('/api/v1/appearance', ['X-Storefront-Preview' => '1', 'X-Storefront-Secret' => 'short'])
            ->assertJsonPath('data.preview', false);
    }

    public function test_invalid_design_values_are_refused(): void
    {
        $editor = $this->staff(StaffRole::ContentEditor);

        foreach ([
            ['colors' => ['primary' => 'red']],
            ['fonts' => ['heading' => 'Comic Sans']],
            ['header_style' => 'not-in-theme'],
            ['header_color' => 'neon'],
            ['footer_color' => 'neon'],
            ['dark_mode' => 'sometimes'],
            ['footer_style' => 'not-in-theme'],
            ['logo_media_id' => 999],
        ] as $bad) {
            try {
                $this->service->saveDesign(array_replace_recursive($this->designInput(), $bad), $editor);
                $this->fail('Should refuse '.json_encode($bad));
            } catch (AppearanceRuleViolation) {
            }
        }
        $this->assertFalse($this->service->hasUnpublishedChanges());
    }

    public function test_header_layout_colour_and_sticky_reach_the_storefront(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        // Older published documents have no header colour/sticky keys: they read as light, not sticky.
        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.design.header_color', 'light')
            ->assertJsonPath('data.design.header_sticky', false);

        $this->service->saveDesign(array_replace($this->designInput(), [
            'header_style' => 'inline', 'header_color' => 'dark', 'header_sticky' => true,
        ]), $owner);
        $this->service->publish($owner);

        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.design.header_style', 'inline')
            ->assertJsonPath('data.design.header_color', 'dark')
            ->assertJsonPath('data.design.header_sticky', true);

        $this->service->saveDesign(array_replace($this->designInput(), ['footer_style' => 'brand', 'footer_color' => 'primary']), $owner);
        $this->service->publish($owner);
        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.design.footer_style', 'brand')
            ->assertJsonPath('data.design.footer_color', 'primary');

        // Applying a theme preset resets colours and layout but keeps the sticky choice.
        $this->service->activateTheme('electronics', true, $owner);
        $this->assertTrue($this->service->draftData()['design']['header_sticky']);
        $this->assertSame('light', $this->service->draftData()['design']['header_color']);
        $this->assertSame('light', $this->service->draftData()['design']['footer_color']);
    }

    public function test_storefront_dark_mode_setting_is_saved_kept_by_presets_and_published(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        // Older documents have no dark_mode key: the store shows the switch, starting light.
        $this->getJson('/api/v1/appearance')->assertOk()->assertJsonPath('data.design.dark_mode', 'switch');

        $this->service->saveDesign(array_replace($this->designInput(), ['dark_mode' => 'off']), $owner);
        $this->service->activateTheme('electronics', true, $owner);
        $this->assertSame('off', $this->service->draftData()['design']['dark_mode']);

        $this->service->saveDesign(array_replace($this->designInput(), ['dark_mode' => 'auto']), $owner);
        $this->service->publish($owner);
        $this->getJson('/api/v1/appearance')->assertOk()->assertJsonPath('data.design.dark_mode', 'auto');
    }

    public function test_homepage_seo_text_is_plain_limited_kept_by_presets_and_published(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        $this->getJson('/api/v1/appearance')->assertOk()->assertJsonPath('data.design.home_seo.title', null);

        $this->service->saveDesign(array_replace($this->designInput(), [
            'home_seo_title' => '  Baby <b>clothes</b> and gifts ',
            'home_seo_description' => "Clothes, toys and\ncare for babies.",
        ]), $owner);
        $this->service->activateTheme('electronics', true, $owner);
        $this->assertSame('Baby clothes and gifts', $this->service->draftData()['design']['home_seo_title']);

        try {
            $this->service->saveDesign(array_replace($this->designInput(), ['home_seo_description' => str_repeat('a', 161)]), $owner);
            $this->fail('A 161-character description should be refused.');
        } catch (AppearanceRuleViolation $e) {
            $this->assertSame('home_seo_description', $e->field);
        }

        $this->service->publish($owner);
        $this->getJson('/api/v1/appearance')->assertOk()
            ->assertJsonPath('data.design.home_seo.title', 'Baby clothes and gifts')
            ->assertJsonPath('data.design.home_seo.description', 'Clothes, toys and care for babies.');
    }

    public function test_custom_css_is_owner_only_and_validated(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        $manager = $this->staff(StaffRole::Manager);

        foreach (['@import url(https://x.test/a.css);', 'a{background:url(javascript:alert(1))}', '</style><script>', 'a{width:expression(1)}', 'a{background:url(http://x.test/a.png)}', 'a{content:"\\3c"}'] as $css) {
            try {
                CustomCss::validate($css);
                $this->fail("Should refuse {$css}");
            } catch (AppearanceRuleViolation) {
            }
        }
        $this->assertSame('.x{color:red;background:url(/a.png)}', CustomCss::validate('.x{color:red;background:url(/a.png)}'));

        $this->service->saveCustomise(['custom_css' => '.x{color:red}', 'verification' => ['google' => 'abc123XYZ_-']], $owner);
        $this->assertSame('.x{color:red}', $this->service->draftData()['customise']['custom_css']);

        $this->expectException(AuthorizationException::class);
        $this->service->saveCustomise(['custom_css' => ''], $manager);
    }

    public function test_switching_theme_with_preset_keeps_a_backup_and_rollback_restores(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        $this->service->saveDesign($this->designInput(['primary' => '#2F6690']), $owner);
        $first = $this->service->publish($owner);

        $this->service->activateTheme('baby', applyPreset: true, actor: $owner);
        $this->assertSame('#B83E70', $this->service->draftData()['design']['colors']['primary']);
        $this->assertSame(1, AppearanceVersion::query()->where('status', 'backup')->count());
        $this->service->publish($owner);
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.design.colors.primary', '#B83E70');

        $this->service->rollback($first, $owner);
        $this->getJson('/api/v1/appearance')->assertJsonPath('data.design.colors.primary', '#2F6690');
        $this->assertSame('#2F6690', $this->service->draftData()['design']['colors']['primary']);
    }

    public function test_only_the_last_ten_published_versions_are_kept(): void
    {
        $owner = $this->staff(StaffRole::Owner);
        for ($i = 0; $i < 12; $i++) {
            $this->service->saveDesign($this->designInput(['primary' => sprintf('#2F66%02d', $i)]), $owner);
            $this->service->publish($owner);
        }
        $this->assertSame(AppearanceService::KEEP_PUBLISHED, AppearanceVersion::query()->where('status', 'published')->count());
        $this->assertSame(1, AppearanceVersion::query()->where('status', 'draft')->count());
    }

    public function test_order_support_cannot_edit_appearance(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->service->saveDesign($this->designInput(), $this->staff(StaffRole::OrderSupport));
    }

    public function test_live_document_cached_by_an_older_release_gets_new_design_keys(): void
    {
        // An older release cached the live document before header_color/footer_color existed.
        $old = $this->service->live();
        unset($old['design']['header_color'], $old['design']['header_sticky'], $old['design']['footer_color'], $old['design']['dark_mode']);
        Cache::forever('appearance:live', $old);

        $live = $this->service->live();
        $this->assertSame('light', $live['design']['header_color']);
        $this->assertFalse($live['design']['header_sticky']);
        $this->assertSame('switch', $live['design']['dark_mode']);
        $this->getJson('/api/v1/appearance')->assertOk()->assertJsonPath('data.design.header_color', 'light');
    }
}
