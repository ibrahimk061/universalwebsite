<?php

namespace App\Filament\Support;

use App\Domain\Appearance\Services\AppearanceService;
use App\Domain\Media\Models\Media;
use Illuminate\Support\HtmlString;
use Throwable;

/**
 * Light/dark mode helpers for the admin.
 *
 * Filament already supports dark mode (the theme is kept in localStorage and
 * a "dark" class on <html>). This adds a one-click sun/moon button in the top
 * bar, like the FlowTech admin, and CSS variables that our own inline-styled
 * pages use so they follow the mode instead of hard-coding white.
 */
final class AdminTheme
{
    public static function styles(): HtmlString
    {
        return new HtmlString(<<<'HTML'
<style>
:root{--bb-card-bg:#fff;--bb-raised:#fff;--bb-accent:var(--primary-600);--bb-serp-url:#4d5156;--bb-serp-title:#1a0dab}
.dark{--bb-card-bg:var(--gray-900);--bb-raised:var(--gray-700);--bb-accent:var(--primary-400);--bb-serp-url:#bdc1c6;--bb-serp-title:#8ab4f8}
.bb-theme-toggle{display:grid;place-items:center;width:2.25rem;height:2.25rem;border-radius:999px;color:var(--gray-500);transition:background-color .15s,color .15s}
.bb-theme-toggle:hover{background:rgba(127,127,127,.12);color:var(--gray-700)}
.dark .bb-theme-toggle:hover{color:var(--gray-200)}
.bb-theme-toggle:focus-visible{outline:2px solid var(--primary-500);outline-offset:2px}
.bb-theme-toggle svg{width:1.25rem;height:1.25rem}
</style>
HTML);
    }

    /** Sun/moon button. Uses Filament's own 'theme-changed' event, so the choice is saved the same way. */
    public static function toggle(): HtmlString
    {
        return new HtmlString(<<<'HTML'
<button type="button" class="bb-theme-toggle"
    x-data
    x-on:click="$dispatch('theme-changed', $store.theme === 'dark' ? 'light' : 'dark')"
    x-bind:aria-label="$store.theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
    x-bind:title="$store.theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
    aria-label="Switch between light and dark mode">
    <svg x-show="$store.theme === 'dark'" x-cloak xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-4.227-1.591 1.591M5.25 12H3m4.227-4.773L5.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z"/></svg>
    <svg x-show="$store.theme !== 'dark'" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.72 9.72 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z"/></svg>
</button>
HTML);
    }

    /**
     * The store logo from the published Appearance → Design, for the admin
     * top bar and login page; null falls back to the store name as text.
     * The dark-mode logo falls back to the normal one.
     */
    public static function logoUrl(bool $dark = false): ?string
    {
        try {
            $design = app(AppearanceService::class)->live()['design'];
            $id = $dark ? ($design['dark_logo_media_id'] ?? null) ?? ($design['logo_media_id'] ?? null) : ($design['logo_media_id'] ?? null);

            return $id !== null ? Media::query()->find($id)?->url() : null;
        } catch (Throwable) {
            return null; // Never let a missing logo break the admin.
        }
    }
}
