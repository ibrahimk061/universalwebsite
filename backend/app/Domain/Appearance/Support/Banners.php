<?php

namespace App\Domain\Appearance\Support;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use Illuminate\Support\Str;

/**
 * Popup and top-bar promo banners (docs/THEME_SYSTEM.md §2) with
 * schedule, pages and a frequency cap the storefront enforces per visitor.
 */
final class Banners
{
    public const MAX = 10;

    public const KINDS = ['popup' => 'Popup', 'top_bar' => 'Top promo bar'];

    public const PAGES = ['all' => 'All pages', 'home' => 'Home page only'];

    public const FREQUENCY = ['every_visit' => 'Every visit', 'once_per_session' => 'Once per visit session', 'once_per_day' => 'Once a day', 'once' => 'Only once'];

    /**
     * @param  array<int, mixed>  $input
     * @return list<array<string, mixed>>
     */
    public static function normalise(array $input): array
    {
        $input = array_values($input);
        if (count($input) > self::MAX) {
            throw new AppearanceRuleViolation('Use at most '.self::MAX.' banners.', 'banners');
        }
        $out = [];
        foreach ($input as $i => $b) {
            $b = (array) $b;
            $f = "banners.{$i}";
            $kind = Fields::oneOf($b['kind'] ?? null, self::KINDS, "{$f}.kind");
            $banner = [
                'id' => is_string($b['id'] ?? null) && Str::isUuid($b['id']) ? $b['id'] : (string) Str::uuid(),
                'enabled' => (bool) ($b['enabled'] ?? true),
                'kind' => $kind,
                'name' => Fields::text($b['name'] ?? null, 80, "{$f}.name", true),
                'text' => Fields::text($b['text'] ?? null, 150, "{$f}.text", $kind === 'top_bar'),
                'image_media_id' => Fields::image($b['image_media_id'] ?? null, "{$f}.image_media_id", $kind === 'popup'),
                'mobile_image_media_id' => Fields::image($b['mobile_image_media_id'] ?? null, "{$f}.mobile_image_media_id"),
                'alt' => Fields::text($b['alt'] ?? null, 150, "{$f}.alt"),
                'link' => Fields::url($b['link'] ?? null, "{$f}.link"),
                'button_label' => Fields::text($b['button_label'] ?? null, 30, "{$f}.button_label"),
                'pages' => Fields::oneOf($b['pages'] ?? null, self::PAGES, "{$f}.pages", 'all'),
                'frequency' => Fields::oneOf($b['frequency'] ?? null, self::FREQUENCY, "{$f}.frequency", 'once_per_day'),
                'starts_at' => Fields::datetime($b['starts_at'] ?? null, "{$f}.starts_at"),
                'ends_at' => Fields::datetime($b['ends_at'] ?? null, "{$f}.ends_at"),
            ];
            Fields::schedule($banner, $f);
            $out[] = $banner;
        }

        return $out;
    }
}
