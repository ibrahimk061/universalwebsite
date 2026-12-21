<?php

namespace App\Domain\Appearance\Support;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Support\Html\RichText;
use Illuminate\Support\Str;

/**
 * Homepage section library (docs/THEME_SYSTEM.md §2.1). Each section is
 * {id, type, data} where data holds the common settings (enabled,
 * title, variant, visible_on, starts_at, ends_at) plus type settings.
 * Testimonials must be real customer quotes entered by staff.
 */
final class Sections
{
    public const MAX_SECTIONS = 30;

    /** type => [label, variants] */
    public const TYPES = [
        'hero_slider' => ['Hero slider (+ promo tiles)', ['default', 'compact']],
        'image_banner' => ['Image banner', ['full', 'contained']],
        'dual_promo' => ['Two promo banners', ['default']],
        'offer_banners' => ['Offer banners (2 to 4, several layouts)', ['row', 'feature', 'wide-narrow']],
        'marquee' => ['Scrolling text', ['default']],
        'promo_strip' => ['Offer strip (big value + text + button)', ['dark', 'primary', 'light']],
        'product_grid' => ['Products (featured, new, category, sale, hand-picked)', ['grid', 'carousel', 'bordered', 'panel']],
        'deal_countdown' => ['Deal countdown (sales with an end date)', ['grid', 'carousel']],
        'category_showcase' => ['Category showcase', ['circles', 'tiles', 'cards', 'carousel', 'mosaic']],
        'category_tabs' => ['Products by category (tabs)', ['grid', 'carousel']],
        'brand_showcase' => ['Brand logos', ['strip', 'grid']],
        'service_cards' => ['Service cards', ['default']],
        'testimonials' => ['Customer quotes (typed in by staff)', ['default', 'carousel', 'quote']],
        'product_reviews' => ['Latest product reviews (approved, verified buyers)', ['grid', 'carousel']],
        'video' => ['Video', ['default']],
        'rich_text' => ['Text block (SEO)', ['default']],
        'faq' => ['FAQ', ['default']],
    ];

    public const VISIBLE_ON = ['all' => 'All devices', 'mobile' => 'Mobile only', 'desktop' => 'Desktop only'];

    public const PRODUCT_SOURCES = [
        'featured' => 'Featured products', 'latest' => 'New arrivals', 'sale' => 'On sale',
        'category' => 'From a category', 'manual' => 'Hand-picked',
    ];

    public const SERVICE_ICONS = [
        'truck' => 'Delivery', 'cash' => 'Cash on delivery', 'shield' => 'Genuine products', 'return' => 'Easy returns',
        'support' => 'Support', 'gift' => 'Gift wrap', 'heart' => 'Care', 'clock' => 'Fast',
    ];

    public const VIDEO_HOSTS = ['www.youtube.com', 'youtube.com', 'youtu.be', 'www.youtube-nocookie.com', 'vimeo.com', 'player.vimeo.com'];

    /**
     * @param  array<int, mixed>  $input  Filament Builder items [{type, data}]
     * @return list<array<string, mixed>>
     */
    public static function normalise(array $input): array
    {
        $input = array_values($input);
        if (count($input) > self::MAX_SECTIONS) {
            throw new AppearanceRuleViolation('Use at most '.self::MAX_SECTIONS.' sections.', 'sections');
        }
        $out = [];
        foreach ($input as $i => $raw) {
            $raw = (array) $raw;
            $field = "sections.{$i}";
            $type = $raw['type'] ?? null;
            if (! is_string($type) || ! array_key_exists($type, self::TYPES)) {
                throw new AppearanceRuleViolation('Unknown section type.', $field);
            }
            $d = (array) ($raw['data'] ?? []);
            $data = [
                'id' => is_string($d['id'] ?? null) && Str::isUuid($d['id']) ? $d['id'] : (string) Str::uuid(),
                'enabled' => (bool) ($d['enabled'] ?? true),
                'title' => Fields::text($d['title'] ?? null, 80, "{$field}.title"),
                'variant' => Fields::oneOf($d['variant'] ?? null, self::TYPES[$type][1], "{$field}.variant", self::TYPES[$type][1][0]),
                'visible_on' => Fields::oneOf($d['visible_on'] ?? null, self::VISIBLE_ON, "{$field}.visible_on", 'all'),
                'starts_at' => Fields::datetime($d['starts_at'] ?? null, "{$field}.starts_at"),
                'ends_at' => Fields::datetime($d['ends_at'] ?? null, "{$field}.ends_at"),
            ];
            Fields::schedule($data, $field);
            $out[] = ['type' => $type, 'data' => $data + self::settings($type, $d, $field)];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function settings(string $type, array $d, string $field): array
    {
        return match ($type) {
            'hero_slider' => self::hero($d, $field),
            'image_banner' => [
                'image_media_id' => Fields::image($d['image_media_id'] ?? null, "{$field}.image_media_id", true),
                'mobile_image_media_id' => Fields::image($d['mobile_image_media_id'] ?? null, "{$field}.mobile_image_media_id"),
                'alt' => Fields::text($d['alt'] ?? null, 150, "{$field}.alt"),
                'link' => Fields::url($d['link'] ?? null, "{$field}.link"),
            ],
            'dual_promo' => ['tiles' => self::tiles((array) ($d['tiles'] ?? []), 2, 2, "{$field}.tiles")],
            'offer_banners' => self::offers($d, (string) Fields::oneOf($d['variant'] ?? null, self::TYPES['offer_banners'][1], "{$field}.variant", 'row'), $field),
            'marquee' => self::marquee($d, $field),
            'promo_strip' => self::promoStrip($d, $field),
            'product_grid' => self::productGrid($d, $field),
            'deal_countdown' => self::deals($d, $field),
            'category_showcase' => self::categories($d, $field),
            'category_tabs' => self::categoryTabs($d, $field),
            'brand_showcase' => self::brands($d, $field),
            'service_cards' => self::serviceCards($d, $field),
            'testimonials' => self::testimonials($d, $field),
            'product_reviews' => self::productReviews($d, $field),
            'video' => self::video($d, $field),
            'rich_text' => ['html' => RichText::clean(is_string($d['html'] ?? null) ? $d['html'] : null)
                ?? throw new AppearanceRuleViolation('Add some text.', "{$field}.html")],
            'faq' => self::faq($d, $field),
        };
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function hero(array $d, string $field): array
    {
        $slides = array_values((array) ($d['slides'] ?? []));
        Fields::count($slides, 1, 6, "{$field}.slides", 'slides');
        $out = [];
        foreach ($slides as $i => $s) {
            $s = (array) $s;
            $f = "{$field}.slides.{$i}";
            $ctaLabel = Fields::text($s['cta_label'] ?? null, 30, "{$f}.cta_label");
            $out[] = [
                'image_media_id' => Fields::image($s['image_media_id'] ?? null, "{$f}.image_media_id", true),
                'mobile_image_media_id' => Fields::image($s['mobile_image_media_id'] ?? null, "{$f}.mobile_image_media_id"),
                'heading' => Fields::text($s['heading'] ?? null, 80, "{$f}.heading"),
                'text' => Fields::text($s['text'] ?? null, 200, "{$f}.text"),
                'cta_label' => $ctaLabel,
                'link' => Fields::url($s['link'] ?? null, "{$f}.link", $ctaLabel !== null),
            ];
        }

        return ['slides' => $out, 'tiles' => self::tiles((array) ($d['tiles'] ?? []), 0, 2, "{$field}.tiles")];
    }

    /** Banners each layout needs: [min, max]. */
    public const OFFER_LAYOUTS = ['row' => [2, 4], 'feature' => [3, 3], 'wide-narrow' => [2, 2]];

    /**
     * Offer banners: an image with optional heading, short text and button,
     * laid out by the chosen style (equal row, one large + two stacked, or wide + narrow).
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function offers(array $d, string $variant, string $field): array
    {
        $items = array_values((array) ($d['items'] ?? []));
        [$min, $max] = self::OFFER_LAYOUTS[$variant];
        if (count($items) < $min || count($items) > $max) {
            throw new AppearanceRuleViolation(
                $min === $max ? "This style needs exactly {$min} banners." : "This style needs {$min} to {$max} banners.",
                "{$field}.items",
            );
        }
        $out = [];
        foreach ($items as $i => $item) {
            $item = (array) $item;
            $f = "{$field}.items.{$i}";
            $out[] = [
                'image_media_id' => Fields::image($item['image_media_id'] ?? null, "{$f}.image_media_id", true),
                'heading' => Fields::text($item['heading'] ?? null, 60, "{$f}.heading"),
                'text' => Fields::text($item['text'] ?? null, 120, "{$f}.text"),
                'cta_label' => Fields::text($item['cta_label'] ?? null, 30, "{$f}.cta_label"),
                'link' => Fields::url($item['link'] ?? null, "{$f}.link", true),
            ];
        }

        return ['items' => $out];
    }

    /**
     * @param  array<int, mixed>  $tiles
     * @return list<array<string, mixed>>
     */
    private static function tiles(array $tiles, int $min, int $max, string $field): array
    {
        $tiles = array_values($tiles);
        Fields::count($tiles, $min, $max, $field, 'promo tiles');
        $out = [];
        foreach ($tiles as $i => $t) {
            $t = (array) $t;
            $out[] = [
                'image_media_id' => Fields::image($t['image_media_id'] ?? null, "{$field}.{$i}.image_media_id", true),
                'label' => Fields::text($t['label'] ?? null, 60, "{$field}.{$i}.label"),
                'link' => Fields::url($t['link'] ?? null, "{$field}.{$i}.link", true),
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function marquee(array $d, string $field): array
    {
        $messages = array_values(array_filter(array_map(
            fn ($m) => is_array($m) ? ($m['text'] ?? null) : $m,
            (array) ($d['messages'] ?? []),
        ), fn ($m) => $m !== null && trim((string) $m) !== ''));
        Fields::count($messages, 1, 10, "{$field}.messages", 'messages');

        return [
            'messages' => array_map(fn ($m, $i) => (string) Fields::text($m, 120, "{$field}.messages.{$i}"), $messages, array_keys($messages)),
            'link' => Fields::url($d['link'] ?? null, "{$field}.link"),
        ];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function productGrid(array $d, string $field): array
    {
        $source = Fields::oneOf($d['source'] ?? null, self::PRODUCT_SOURCES, "{$field}.source");
        $limit = (int) ($d['limit'] ?? 8);
        if ($limit < 4 || $limit > 24) {
            throw new AppearanceRuleViolation('Show between 4 and 24 products.', "{$field}.limit");
        }
        $out = [
            'source' => $source, 'limit' => $limit, 'category_id' => null, 'product_ids' => [],
            'view_all_link' => Fields::url($d['view_all_link'] ?? null, "{$field}.view_all_link"),
            'banner' => self::sideBanner((array) ($d['banner'] ?? []), "{$field}.banner"),
        ];
        if ($source === 'category') {
            $id = (int) ($d['category_id'] ?? 0);
            if (! Category::query()->whereKey($id)->exists()) {
                throw new AppearanceRuleViolation('Choose a category.', "{$field}.category_id");
            }
            $out['category_id'] = $id;
        }
        if ($source === 'manual') {
            $ids = Fields::ids((array) ($d['product_ids'] ?? []));
            Fields::count($ids, 1, 24, "{$field}.product_ids", 'products');
            if (Product::query()->whereIn('id', $ids)->count() !== count($ids)) {
                throw new AppearanceRuleViolation('Some chosen products no longer exist.', "{$field}.product_ids");
            }
            $out['product_ids'] = $ids;
        }

        return $out;
    }

    public const BANNER_TONES = ['dark' => 'Dark (white text)', 'light' => 'Light (dark text)', 'primary' => 'Theme colour (white text)'];

    /**
     * Optional promo banner beside a product section. Null when it has neither
     * an image nor a heading (the section then shows products only).
     *
     * @param  array<string, mixed>  $b
     * @return array<string, mixed>|null
     */
    private static function sideBanner(array $b, string $field): ?array
    {
        $out = [
            'image_media_id' => Fields::image($b['image_media_id'] ?? null, "{$field}.image_media_id"),
            'eyebrow' => Fields::text($b['eyebrow'] ?? null, 40, "{$field}.eyebrow"),
            'heading' => Fields::text($b['heading'] ?? null, 60, "{$field}.heading"),
            'text' => Fields::text($b['text'] ?? null, 120, "{$field}.text"),
            'cta_label' => Fields::text($b['cta_label'] ?? null, 30, "{$field}.cta_label"),
            'link' => Fields::url($b['link'] ?? null, "{$field}.link"),
            'tone' => Fields::oneOf($b['tone'] ?? null, self::BANNER_TONES, "{$field}.tone", 'dark'),
        ];
        if ($out['image_media_id'] === null && $out['heading'] === null) {
            return null;
        }
        if ($out['cta_label'] !== null && $out['link'] === null) {
            throw new AppearanceRuleViolation('Add a link for the button.', "{$field}.link");
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function promoStrip(array $d, string $field): array
    {
        $out = [
            'highlight' => Fields::text($d['highlight'] ?? null, 12, "{$field}.highlight"),
            'highlight_note' => Fields::text($d['highlight_note'] ?? null, 12, "{$field}.highlight_note"),
            'heading' => Fields::text($d['heading'] ?? null, 60, "{$field}.heading", true),
            'text' => Fields::text($d['text'] ?? null, 140, "{$field}.text"),
            'cta_label' => Fields::text($d['cta_label'] ?? null, 30, "{$field}.cta_label"),
            'link' => Fields::url($d['link'] ?? null, "{$field}.link"),
            'image_media_id' => Fields::image($d['image_media_id'] ?? null, "{$field}.image_media_id"),
        ];
        if ($out['cta_label'] !== null && $out['link'] === null) {
            throw new AppearanceRuleViolation('Add a link for the button.', "{$field}.link");
        }

        return $out;
    }

    /**
     * Products whose sale has a real end time; each card counts down to it.
     * "sale" picks them automatically (ending soonest first); "manual" lets
     * staff choose, but products without a dated sale are still left out.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function deals(array $d, string $field): array
    {
        $source = Fields::oneOf($d['source'] ?? null, ['sale' => 'Every dated sale', 'manual' => 'Hand-picked'], "{$field}.source", 'sale');
        $limit = (int) ($d['limit'] ?? 8);
        if ($limit < 4 || $limit > 12) {
            throw new AppearanceRuleViolation('Show between 4 and 12 products.', "{$field}.limit");
        }
        $ids = [];
        if ($source === 'manual') {
            $ids = Fields::ids((array) ($d['product_ids'] ?? []));
            Fields::count($ids, 1, 12, "{$field}.product_ids", 'products');
            if (Product::query()->whereIn('id', $ids)->count() !== count($ids)) {
                throw new AppearanceRuleViolation('Some chosen products no longer exist.', "{$field}.product_ids");
            }
        }

        return ['source' => $source, 'limit' => $limit, 'product_ids' => $ids, 'view_all_link' => Fields::url($d['view_all_link'] ?? null, "{$field}.view_all_link")];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function categories(array $d, string $field): array
    {
        $ids = Fields::ids((array) ($d['category_ids'] ?? []));
        Fields::count($ids, 1, 12, "{$field}.category_ids", 'categories');
        if (Category::query()->whereIn('id', $ids)->count() !== count($ids)) {
            throw new AppearanceRuleViolation('Some chosen categories no longer exist.', "{$field}.category_ids");
        }

        return ['category_ids' => $ids];
    }

    /**
     * One tab per category, each showing that category's newest products.
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function categoryTabs(array $d, string $field): array
    {
        $ids = Fields::ids((array) ($d['category_ids'] ?? []));
        Fields::count($ids, 2, 6, "{$field}.category_ids", 'categories');
        if (Category::query()->whereIn('id', $ids)->count() !== count($ids)) {
            throw new AppearanceRuleViolation('Some chosen categories no longer exist.', "{$field}.category_ids");
        }
        $limit = (int) ($d['limit'] ?? 8);
        if ($limit < 4 || $limit > 12) {
            throw new AppearanceRuleViolation('Show between 4 and 12 products per tab.', "{$field}.limit");
        }

        return ['category_ids' => $ids, 'limit' => $limit];
    }

    /**
     * Brand logos in the staff's order, each with an optional link (brands have
     * no page of their own, so staff point it at a filtered category or search).
     *
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function brands(array $d, string $field): array
    {
        $items = array_values((array) ($d['items'] ?? []));
        Fields::count($items, 1, 24, "{$field}.items", 'brands');
        $out = [];
        foreach ($items as $i => $item) {
            $item = (array) $item;
            $id = (int) ($item['brand_id'] ?? 0);
            if ($id <= 0 || in_array($id, array_column($out, 'brand_id'), true)) {
                throw new AppearanceRuleViolation('Choose each brand once.', "{$field}.items.{$i}.brand_id");
            }
            $out[] = ['brand_id' => $id, 'link' => Fields::url($item['link'] ?? null, "{$field}.items.{$i}.link")];
        }
        if (Brand::query()->whereIn('id', array_column($out, 'brand_id'))->count() !== count($out)) {
            throw new AppearanceRuleViolation('Some chosen brands no longer exist.', "{$field}.items");
        }

        return ['items' => $out];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function serviceCards(array $d, string $field): array
    {
        $cards = array_values((array) ($d['cards'] ?? []));
        Fields::count($cards, 1, 6, "{$field}.cards", 'cards');

        return ['cards' => array_map(fn ($c, $i) => [
            'icon' => Fields::oneOf(((array) $c)['icon'] ?? null, self::SERVICE_ICONS, "{$field}.cards.{$i}.icon"),
            'title' => Fields::text(((array) $c)['title'] ?? null, 40, "{$field}.cards.{$i}.title", true),
            'text' => Fields::text(((array) $c)['text'] ?? null, 120, "{$field}.cards.{$i}.text"),
        ], $cards, array_keys($cards))];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function productReviews(array $d, string $field): array
    {
        $limit = (int) ($d['limit'] ?? 6);
        if ($limit < 3 || $limit > 12) {
            throw new AppearanceRuleViolation('Show between 3 and 12 reviews.', "{$field}.limit");
        }

        return ['limit' => $limit];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function testimonials(array $d, string $field): array
    {
        $items = array_values((array) ($d['items'] ?? []));
        Fields::count($items, 1, 12, "{$field}.items", 'reviews');

        return ['items' => array_map(fn ($t, $i) => [
            'name' => Fields::text(((array) $t)['name'] ?? null, 60, "{$field}.items.{$i}.name", true),
            'location' => Fields::text(((array) $t)['location'] ?? null, 60, "{$field}.items.{$i}.location"),
            'quote' => Fields::text(((array) $t)['quote'] ?? null, 400, "{$field}.items.{$i}.quote", true),
        ], $items, array_keys($items))];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function video(array $d, string $field): array
    {
        $url = trim((string) ($d['url'] ?? ''));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (! SafeUrl::isHttps($url) || ! in_array($host, self::VIDEO_HOSTS, true)) {
            throw new AppearanceRuleViolation('Use an https YouTube or Vimeo link.', "{$field}.url");
        }

        return ['url' => $url];
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>
     */
    private static function faq(array $d, string $field): array
    {
        $items = array_values((array) ($d['items'] ?? []));
        Fields::count($items, 1, 20, "{$field}.items", 'questions');

        return ['items' => array_map(function ($q, $i) use ($field) {
            $answer = RichText::clean(is_string(((array) $q)['answer'] ?? null) ? $q['answer'] : null);
            if ($answer === null) {
                throw new AppearanceRuleViolation('Add an answer.', "{$field}.items.{$i}.answer");
            }

            return ['question' => Fields::text(((array) $q)['question'] ?? null, 200, "{$field}.items.{$i}.question", true), 'answer' => $answer];
        }, $items, array_keys($items))];
    }
}
