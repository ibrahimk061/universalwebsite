<?php

namespace App\Domain\Routing\Services;

use App\Domain\Routing\Exceptions\SlugUnavailable;
use App\Domain\Routing\Models\Slug;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Root-level URL namespace (owner decision D-3): products, pages and
 * top-level categories share /{slug}/. Call inside the owning transaction.
 */
final class SlugRegistry
{
    public const PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const MAX_LENGTH = 120;

    /** Fixed storefront routes and technical paths that content may never use. */
    public const RESERVED = [
        'account', 'admin', 'api', 'assets', 'blog', 'bn', 'brand', 'brands', 'cart',
        'categories', 'category', 'checkout', 'compare', 'contact', 'en', 'favicon.ico',
        'forgot-password', 'health', 'images', 'login', 'logout', 'offers', 'order',
        'orders', 'page', 'pages', 'preview', 'product', 'products', 'register',
        'reset-password', 'robots.txt', 'search', 'shop', 'sitemap', 'sitemap.xml',
        'static', 'storage', 'track-order', 'up', 'wishlist', '_next',
    ];

    public static function isReserved(string $slug): bool
    {
        return in_array($slug, self::RESERVED, true);
    }

    public static function isValidFormat(string $slug): bool
    {
        return strlen($slug) <= self::MAX_LENGTH && preg_match(self::PATTERN, $slug) === 1;
    }

    /**
     * Suggest a slug from a name. Bengali is transliterated
     * ("শিশুর পোশাক" → "sisur-posak"); editors may want an English slug instead.
     * Returns '' when nothing usable is left (e.g. only symbols).
     */
    public static function suggest(string $name): string
    {
        return Str::limit(Str::slug($name), self::MAX_LENGTH, '');
    }

    public function isAvailable(string $slug, ?Model $owner = null): bool
    {
        if (self::isReserved($slug)) {
            return false;
        }

        $existing = Slug::query()->find($slug);

        return $existing === null || ($owner !== null && $this->owns($existing, $owner));
    }

    /**
     * Claim $slug for $owner, replacing any slug it held before.
     *
     * @throws SlugUnavailable
     */
    public function claim(string $slug, Model $owner): void
    {
        if (! self::isValidFormat($slug)) {
            throw SlugUnavailable::invalid($slug);
        }
        if (self::isReserved($slug)) {
            throw SlugUnavailable::reserved($slug);
        }

        $existing = Slug::query()->lockForUpdate()->find($slug);
        if ($existing !== null) {
            if ($this->owns($existing, $owner)) {
                return;
            }
            throw SlugUnavailable::taken($slug);
        }

        $this->release($owner);

        try {
            Slug::query()->create([
                'slug' => $slug,
                'sluggable_type' => $owner->getMorphClass(),
                'sluggable_id' => $owner->getKey(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw SlugUnavailable::taken($slug); // lost a race with another save
        }
    }

    public function release(Model $owner): void
    {
        Slug::query()
            ->where('sluggable_type', $owner->getMorphClass())
            ->where('sluggable_id', $owner->getKey())
            ->delete();
    }

    private function owns(Slug $slug, Model $owner): bool
    {
        return $slug->sluggable_type === $owner->getMorphClass()
            && (int) $slug->sluggable_id === (int) $owner->getKey();
    }
}
