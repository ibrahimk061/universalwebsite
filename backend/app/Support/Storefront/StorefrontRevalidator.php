<?php

namespace App\Support\Storefront;

use App\Domain\Appearance\Services\AppearanceService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Asks the storefront to drop cached data for some tags (POST /api/revalidate/
 * with the shared secret). Best effort: the storefront also refreshes on a
 * timer, so a failure only delays a change by a few minutes.
 */
final class StorefrontRevalidator
{
    /** Tags the storefront accepts (frontend/lib/appearance.ts CACHE_TAGS). */
    public const TAGS = ['appearance', 'products', 'categories', 'shipping', 'pages'];

    /**
     * @param  list<string>  $tags
     */
    public function revalidate(array $tags, string $reason): void
    {
        $tags = array_values(array_intersect($tags, self::TAGS));
        $url = config('store.revalidate_url');
        $secret = AppearanceService::storefrontSecret();
        if ($tags === [] || ! is_string($url) || $url === '' || $secret === null) {
            return;
        }
        try {
            Http::timeout(3)->withHeaders(['X-Revalidate-Secret' => $secret])->post($url, ['tags' => $tags]);
        } catch (Throwable $e) {
            Log::warning("Storefront revalidation failed ({$reason})", ['error' => $e->getMessage()]);
        }
    }
}
