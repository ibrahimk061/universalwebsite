<?php

namespace App\Domain\Appearance\Services;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Appearance\Models\AppearanceVersion;
use App\Domain\Appearance\Support\Banners;
use App\Domain\Appearance\Support\Contrast;
use App\Domain\Appearance\Support\CustomCss;
use App\Domain\Appearance\Support\Menus;
use App\Domain\Appearance\Support\Sections;
use App\Domain\Appearance\Support\Widgets;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Media\Models\Media;
use App\Models\User;
use App\Support\Storefront\StorefrontRevalidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Store appearance with draft → publish (docs/THEME_SYSTEM.md §2.2).
 *
 * Staff with appearance.manage edit the draft; nothing reaches the
 * storefront until someone with appearance.publish publishes it. Custom
 * CSS and site verification codes need appearance.code (Owner). The last
 * KEEP_PUBLISHED published versions are kept for rollback. Every change
 * is in the "appearance" activity log.
 */
final class AppearanceService
{
    public const KEEP_PUBLISHED = 10;

    public const PREVIEW_TTL_SECONDS = 3600;

    private const CACHE_KEY = 'appearance:live';

    public const COLOR_KEYS = ['primary', 'secondary', 'accent', 'background', 'surface', 'text', 'muted', 'success', 'warning', 'danger'];

    private const STYLE_KEYS = [
        'header_style' => 'header_styles',
        'menu_style' => 'menu_styles',
        'footer_style' => 'footer_styles',
        'product_card_style' => 'product_card_styles',
    ];

    /** Colour of the header's logo row; both coloured options reuse colours whose white-text contrast is checked. */
    public const HEADER_COLORS = ['light' => 'Light', 'primary' => 'Brand colour (primary)', 'dark' => 'Dark (secondary colour)'];

    public const FOOTER_COLORS = self::HEADER_COLORS;

    /** Storefront light/dark mode. 'switch' shows a sun/moon button and starts light; 'auto' starts from the visitor's device setting. */
    public const DARK_MODES = ['switch' => 'Visitors can switch (starts light)', 'auto' => 'Visitors can switch (starts like their device)', 'off' => 'Off (light only)'];

    private const VERIFICATION_KEYS = ['google', 'bing', 'facebook', 'pinterest'];

    public function __construct(private readonly ThemeRegistry $themes) {}

    // ---- Reading ---------------------------------------------------------

    /**
     * The live (published) document, or the default theme's defaults on a fresh install.
     *
     * @return array<string, mixed>
     */
    public function live(): array
    {
        /** @var array<string, mixed> $live */
        $live = Cache::rememberForever(self::CACHE_KEY, function () {
            $published = $this->latestPublished();

            return $published !== null ? $this->normalise($published->data) : $this->defaults($this->themes->defaultId());
        });

        // The cached copy may come from an older release that had fewer design keys:
        // normalising it again (cheap, idempotent) fills them in after an update.
        return $this->normalise($live);
    }

    public function latestPublished(): ?AppearanceVersion
    {
        return AppearanceVersion::query()->where('status', AppearanceVersion::PUBLISHED)->latest('id')->first();
    }

    /** The single draft row, created from the live document on first use. */
    public function draft(): AppearanceVersion
    {
        $draft = AppearanceVersion::query()->where('status', AppearanceVersion::DRAFT)->latest('id')->first();
        if ($draft !== null) {
            return $draft;
        }
        $live = $this->live();

        return AppearanceVersion::query()->create([
            'status' => AppearanceVersion::DRAFT, 'theme' => $live['theme'], 'data' => $live,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function draftData(): array
    {
        return $this->normalise($this->draft()->data);
    }

    public function hasUnpublishedChanges(): bool
    {
        $draft = AppearanceVersion::query()->where('status', AppearanceVersion::DRAFT)->latest('id')->first();

        return $draft !== null && $this->normalise($draft->data) != $this->live();
    }

    /**
     * A full document from a theme's defaults.
     *
     * @return array<string, mixed>
     */
    public function defaults(string $themeId): array
    {
        $theme = $this->themes->find($themeId) ?? throw new AppearanceRuleViolation('Unknown theme.', 'theme');

        return $this->normalise([
            'theme' => $themeId,
            'design' => $theme['default_design'],
        ]);
    }

    /**
     * Fills missing keys so older versions keep working when the document grows.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function normalise(array $data): array
    {
        $themeId = is_string($data['theme'] ?? null) && $this->themes->find($data['theme']) !== null
            ? $data['theme'] : $this->themes->defaultId();
        $defaults = (array) ($this->themes->find($themeId)['default_design'] ?? []);
        $design = array_replace_recursive($defaults, (array) ($data['design'] ?? []));
        $design += ['logo_media_id' => null, 'mobile_logo_media_id' => null, 'dark_logo_media_id' => null, 'favicon_media_id' => null,
            'header_color' => 'light', 'header_sticky' => false, 'footer_color' => 'light', 'dark_mode' => 'switch',
            'home_seo_title' => null, 'home_seo_description' => null];

        return [
            'schema' => 1,
            'theme' => $themeId,
            'design' => $design,
            'customise' => array_replace(['custom_css' => null, 'verification' => []], (array) ($data['customise'] ?? [])),
            'menus' => (array) ($data['menus'] ?? []),
            'widgets' => (array) ($data['widgets'] ?? []),
            'sections' => array_values((array) ($data['sections'] ?? [])),
            'banners' => array_values((array) ($data['banners'] ?? [])),
        ];
    }

    // ---- Editing the draft ---------------------------------------------

    /**
     * Saves the Design page. Returns contrast warnings (saved anyway; shown to staff).
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    public function saveDesign(array $input, User $actor): array
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $draft = $this->draftData();
        $themeId = $draft['theme'];

        $colors = [];
        foreach (self::COLOR_KEYS as $key) {
            $value = $input['colors'][$key] ?? null;
            if (! Contrast::isHex($value)) {
                throw new AppearanceRuleViolation('Enter a colour like #B83E70.', 'colors.'.$key);
            }
            $colors[$key] = strtoupper((string) $value);
        }

        $design = ['colors' => $colors];
        foreach (['heading', 'body'] as $key) {
            $font = $input['fonts'][$key] ?? null;
            if (! is_string($font) || ! array_key_exists($font, ThemeRegistry::FONTS)) {
                throw new AppearanceRuleViolation('Choose a font from the list.', 'fonts.'.$key);
            }
            $design['fonts'][$key] = $font;
        }
        $design['radius'] = $this->oneOf($input['radius'] ?? null, ThemeRegistry::RADII, 'radius');
        $design['button_style'] = $this->oneOf($input['button_style'] ?? null, ThemeRegistry::BUTTON_STYLES, 'button_style');
        foreach (self::STYLE_KEYS as $key => $manifestKey) {
            $design[$key] = $this->oneOf($input[$key] ?? null, $this->themes->options($themeId, $manifestKey), $key);
        }
        $design['header_color'] = $this->oneOf($input['header_color'] ?? 'light', self::HEADER_COLORS, 'header_color');
        $design['header_sticky'] = (bool) ($input['header_sticky'] ?? false);
        $design['footer_color'] = $this->oneOf($input['footer_color'] ?? 'light', self::FOOTER_COLORS, 'footer_color');
        $design['dark_mode'] = $this->oneOf($input['dark_mode'] ?? 'switch', self::DARK_MODES, 'dark_mode');
        foreach (['logo_media_id', 'mobile_logo_media_id', 'dark_logo_media_id', 'favicon_media_id'] as $key) {
            $design[$key] = $this->imageId($input[$key] ?? null, $key);
        }
        // Homepage title/description in search results (staff write them; pre-launch SEO review).
        $design['home_seo_title'] = $this->plainText($input['home_seo_title'] ?? null, 70, 'home_seo_title');
        $design['home_seo_description'] = $this->plainText($input['home_seo_description'] ?? null, 160, 'home_seo_description');

        $this->update($actor, fn (array $data) => ['design' => $design] + $data, 'Design updated');

        return self::contrastIssues($colors);
    }

    /**
     * @param  array<string, mixed>  $input  custom_css, verification.{google,bing,facebook,pinterest}
     */
    public function saveCustomise(array $input, User $actor): void
    {
        $this->authorize($actor, Permission::AppearanceCode);
        $css = CustomCss::validate(isset($input['custom_css']) ? (string) $input['custom_css'] : null);
        $verification = [];
        foreach (self::VERIFICATION_KEYS as $key) {
            $value = trim((string) ($input['verification'][$key] ?? ''));
            if ($value === '') {
                continue;
            }
            if (preg_match('/^[A-Za-z0-9_\-=.]{4,120}$/', $value) !== 1) {
                throw new AppearanceRuleViolation('Paste only the code from the content="…" part of the meta tag.', 'verification.'.$key);
            }
            $verification[$key] = $value;
        }

        $this->update($actor, fn (array $data) => ['customise' => ['custom_css' => $css, 'verification' => $verification]] + $data, 'Customise updated');
    }

    /**
     * @param  array<string, mixed>  $input  location => {active, style, title, items}
     */
    public function saveMenus(array $input, User $actor): void
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $menus = Menus::normalise($input, $this->themes->options($this->draftData()['theme'], 'menu_styles'));
        $this->update($actor, fn (array $data) => ['menus' => $menus] + $data, 'Menus updated');
    }

    /**
     * @param  array<string, mixed>  $input  area => widgets
     */
    public function saveWidgets(array $input, User $actor): void
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $widgets = Widgets::normalise($input);
        $this->update($actor, fn (array $data) => ['widgets' => $widgets] + $data, 'Widgets updated');
    }

    /**
     * @param  array<int, mixed>  $input  Filament Builder items [{type, data}]
     */
    public function saveSections(array $input, User $actor): void
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $sections = Sections::normalise($input);
        $this->update($actor, fn (array $data) => ['sections' => $sections] + $data, 'Sections updated');
    }

    /**
     * @param  array<int, mixed>  $input
     */
    public function saveBanners(array $input, User $actor): void
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $banners = Banners::normalise($input);
        $this->update($actor, fn (array $data) => ['banners' => $banners] + $data, 'Banners updated');
    }

    /**
     * Switch theme in the draft (docs/THEME_SYSTEM.md §1.3). Keeping the
     * layout keeps colours, fonts, menus and sections and only resets styles
     * the new theme does not offer. Applying the preset replaces the design
     * with the theme's defaults; the old draft is kept as a backup.
     */
    public function activateTheme(string $themeId, bool $applyPreset, User $actor): void
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $theme = $this->themes->find($themeId) ?? throw new AppearanceRuleViolation('Unknown theme.', 'theme');

        DB::transaction(function () use ($themeId, $theme, $applyPreset, $actor) {
            $draft = $this->lockedDraft();
            $data = $this->normalise($draft->data);
            if ($applyPreset) {
                AppearanceVersion::query()->create([
                    'status' => AppearanceVersion::BACKUP, 'theme' => $data['theme'], 'data' => $data,
                    'note' => 'Before applying the '.$theme['name'].' preset', 'created_by' => $actor->id,
                ]);
                $data['design'] = array_replace($this->defaults($themeId)['design'], [
                    'logo_media_id' => $data['design']['logo_media_id'],
                    'mobile_logo_media_id' => $data['design']['mobile_logo_media_id'],
                    'dark_logo_media_id' => $data['design']['dark_logo_media_id'],
                    'favicon_media_id' => $data['design']['favicon_media_id'],
                    'header_sticky' => $data['design']['header_sticky'],
                    'dark_mode' => $data['design']['dark_mode'],
                    'home_seo_title' => $data['design']['home_seo_title'] ?? null,
                    'home_seo_description' => $data['design']['home_seo_description'] ?? null,
                ]);
            } else {
                foreach (self::STYLE_KEYS as $key => $manifestKey) {
                    if (! array_key_exists((string) ($data['design'][$key] ?? ''), $this->themes->options($themeId, $manifestKey))) {
                        $data['design'][$key] = $theme['default_design'][$key] ?? array_key_first($this->themes->options($themeId, $manifestKey));
                    }
                }
            }
            $data['theme'] = $themeId;
            $draft->forceFill(['theme' => $themeId, 'data' => $data])->save();
            $this->log($actor, $draft, "Theme set to {$theme['name']}".($applyPreset ? ' (preset applied)' : ' (layout kept)'));
        });
    }

    /** Throws away unpublished changes. */
    public function discardDraft(User $actor): void
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $live = $this->live();
        $draft = $this->draft();
        $draft->forceFill(['theme' => $live['theme'], 'data' => $live])->save();
        $this->log($actor, $draft, 'Draft discarded');
    }

    // ---- Publishing ------------------------------------------------------

    public function publish(User $actor, ?string $note = null): AppearanceVersion
    {
        $this->authorize($actor, Permission::AppearancePublish);

        $version = DB::transaction(function () use ($actor, $note) {
            $draft = $this->lockedDraft();
            $data = $this->normalise($draft->data);
            $version = $this->createPublished($data, $actor, $note);
            $this->prune();

            return $version;
        });
        $this->afterPublish($actor, $version, 'Published');

        return $version;
    }

    /** Re-publishes an older version as a new one and resets the draft to it. */
    public function rollback(AppearanceVersion $target, User $actor): AppearanceVersion
    {
        $this->authorize($actor, Permission::AppearancePublish);
        if (! in_array($target->status, [AppearanceVersion::PUBLISHED, AppearanceVersion::BACKUP], true)) {
            throw new AppearanceRuleViolation('Only a published version or a backup can be restored.', 'version');
        }

        $version = DB::transaction(function () use ($target, $actor) {
            $data = $this->normalise($target->data);
            $version = $this->createPublished($data, $actor, 'Restored version #'.$target->id);
            $this->lockedDraft()->forceFill(['theme' => $data['theme'], 'data' => $data])->save();
            $this->prune();

            return $version;
        });
        $this->afterPublish($actor, $version, 'Rolled back to #'.$target->id);

        return $version;
    }

    // ---- Preview ---------------------------------------------------------

    /** Signed, short-lived token that lets the storefront show the draft. */
    public function previewToken(User $actor, ?int $now = null): string
    {
        $this->authorize($actor, Permission::AppearanceManage);
        $expires = ($now ?? time()) + self::PREVIEW_TTL_SECONDS;

        return $expires.'.'.hash_hmac('sha256', 'appearance-preview|'.$expires, (string) config('app.key'));
    }

    /** The shared storefront secret, or null when it is unset or too short to be safe. */
    public static function storefrontSecret(): ?string
    {
        $secret = config('store.storefront_secret');

        return is_string($secret) && strlen($secret) >= 32 ? $secret : null;
    }

    /**
     * True when the request comes from the storefront server itself, in draft
     * mode (header X-Storefront-Preview: 1 plus the shared secret). The
     * storefront only enters draft mode after checking a signed preview token.
     */
    public static function isStorefrontDraftRequest(?string $previewHeader, ?string $secretHeader): bool
    {
        $secret = self::storefrontSecret();

        return $previewHeader === '1' && $secret !== null && is_string($secretHeader) && hash_equals($secret, $secretHeader);
    }

    public function verifyPreviewToken(?string $token, ?int $now = null): bool
    {
        if (! is_string($token) || preg_match('/^(\d{10})\.([0-9a-f]{64})$/', $token, $m) !== 1) {
            return false;
        }
        $expected = hash_hmac('sha256', 'appearance-preview|'.$m[1], (string) config('app.key'));

        return (int) $m[1] >= ($now ?? time()) && hash_equals($expected, $m[2]);
    }

    // ---- Helpers ---------------------------------------------------------

    /**
     * WCAG AA checks for the pairs the storefront actually uses.
     *
     * @param  array<string, string>  $c
     * @return list<string>
     */
    public static function contrastIssues(array $c): array
    {
        $pairs = [
            ['text', 'background', 'Text on the page background'],
            ['muted', 'background', 'Secondary text on the page background'],
            ['text', 'surface', 'Text on cards'],
            ['primary', 'surface', 'Links and prices in the primary colour on cards'],
            ['danger', 'surface', 'Error messages on cards'],
            ['success', 'surface', 'Success messages on cards'],
            ['warning', 'surface', 'Warning messages on cards'],
        ];
        $issues = [];
        foreach ($pairs as [$fg, $bg, $label]) {
            $ratio = Contrast::ratio($c[$fg], $c[$bg]);
            if ($ratio < Contrast::AA) {
                $issues[] = "{$label}: contrast {$ratio}:1 is below 4.5:1.";
            }
        }
        // Buttons use white text on primary/secondary, and the text colour on accent badges.
        foreach ([['primary', 'Buttons (white text on primary)'], ['secondary', 'Secondary buttons (white text on secondary)']] as [$key, $label]) {
            $ratio = Contrast::ratio('#FFFFFF', $c[$key]);
            if ($ratio < Contrast::AA) {
                $issues[] = "{$label}: contrast {$ratio}:1 is below 4.5:1.";
            }
        }
        $ratio = Contrast::ratio($c['text'], $c['accent']);
        if ($ratio < Contrast::AA) {
            $issues[] = "Badges (text on accent): contrast {$ratio}:1 is below 4.5:1.";
        }

        return $issues;
    }

    /**
     * @param  callable(array<string, mixed>): array<string, mixed>  $change
     */
    private function update(User $actor, callable $change, string $description): void
    {
        DB::transaction(function () use ($actor, $change, $description) {
            $draft = $this->lockedDraft();
            $data = $this->normalise($change($this->normalise($draft->data)));
            $draft->forceFill(['theme' => $data['theme'], 'data' => $data])->save();
            $this->log($actor, $draft, $description);
        });
    }

    private function lockedDraft(): AppearanceVersion
    {
        $id = $this->draft()->id;

        return AppearanceVersion::query()->whereKey($id)->lockForUpdate()->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function createPublished(array $data, User $actor, ?string $note): AppearanceVersion
    {
        return AppearanceVersion::query()->create([
            'status' => AppearanceVersion::PUBLISHED, 'theme' => $data['theme'], 'data' => $data,
            'note' => $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, 255) : null,
            'created_by' => $actor->id, 'published_by' => $actor->id, 'published_at' => now(),
        ]);
    }

    private function prune(): void
    {
        foreach ([AppearanceVersion::PUBLISHED => self::KEEP_PUBLISHED, AppearanceVersion::BACKUP => 5] as $status => $keep) {
            $keepIds = AppearanceVersion::query()->where('status', $status)->latest('id')->limit($keep)->pluck('id');
            AppearanceVersion::query()->where('status', $status)->whereNotIn('id', $keepIds)->delete();
        }
    }

    private function afterPublish(User $actor, AppearanceVersion $version, string $description): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->log($actor, $version, $description);
        $this->revalidateStorefront();
    }

    private function revalidateStorefront(): void
    {
        app(StorefrontRevalidator::class)->revalidate(['appearance'], 'appearance publish');
    }

    private function log(User $actor, AppearanceVersion $subject, string $description): void
    {
        activity('appearance')->performedOn($subject)->causedBy($actor)->log($description);
    }

    /**
     * @param  array<string, string>  $options
     */
    private function oneOf(mixed $value, array $options, string $field): string
    {
        if (! is_string($value) || ! array_key_exists($value, $options)) {
            throw new AppearanceRuleViolation('Choose an option from the list.', $field);
        }

        return $value;
    }

    private function imageId(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $media = Media::query()->find((int) $value);
        if ($media === null || ! str_starts_with($media->mime_type, 'image/')) {
            throw new AppearanceRuleViolation('Choose an image from the media library.', $field);
        }

        return $media->id;
    }

    private function authorize(User $actor, Permission $permission): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can($permission->value)) {
            throw new AuthorizationException('You cannot change this part of the appearance.');
        }
    }

    /** One line of plain text (tags and line breaks removed), or null when empty. */
    private function plainText(mixed $value, int $max, string $field): ?string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', strip_tags((string) ($value ?? ''))));
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) > $max) {
            throw new AppearanceRuleViolation("Keep this under {$max} characters.", $field);
        }

        return $text;
    }
}
