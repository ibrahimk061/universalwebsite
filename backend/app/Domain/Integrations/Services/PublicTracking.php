<?php

namespace App\Domain\Integrations\Services;

use App\Domain\Integrations\Models\Integration;

/**
 * Public tracking IDs for the storefront (docs/TRACKING.md §1). Only active
 * integrations, only their public IDs; secrets never leave the server.
 * With Tag Manager on, GA4 and Pixel are expected as tags inside GTM, so
 * their direct IDs are not returned and nothing is counted twice.
 */
final class PublicTracking
{
    /**
     * @return array{gtm_id: string|null, ga4_id: string|null, pixel_id: string|null}
     */
    public static function config(): array
    {
        $active = Integration::query()
            ->whereIn('provider', ['google_tag_manager', 'google_analytics', 'facebook_pixel'])
            ->where('is_active', true)
            ->get()->keyBy('provider');
        $value = fn (string $provider, string $key): ?string => ($v = $active->get($provider)?->settings[$key] ?? null) === null || $v === '' ? null : (string) $v;

        $gtm = $value('google_tag_manager', 'container_id');

        return [
            'gtm_id' => $gtm,
            'ga4_id' => $gtm === null ? $value('google_analytics', 'measurement_id') : null,
            'pixel_id' => $gtm === null ? $value('facebook_pixel', 'pixel_id') : null,
        ];
    }
}
