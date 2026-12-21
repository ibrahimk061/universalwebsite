<?php

namespace App\Domain\Appearance\Support;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Support\Html\RichText;
use App\Support\Phone\BangladeshPhone;

/**
 * Footer widget areas (docs/THEME_SYSTEM.md §2). Each widget is
 * {type, title, settings}; settings are validated per type and rich
 * text is sanitised. Payment icons list only methods the store accepts:
 * staff pick them, nothing is shown by default.
 */
final class Widgets
{
    public const AREAS = [
        'footer_1' => 'Footer column 1',
        'footer_2' => 'Footer column 2',
        'footer_3' => 'Footer column 3',
        'footer_4' => 'Footer column 4',
        'footer_bottom' => 'Footer bottom bar',
    ];

    public const TYPES = [
        'text' => 'Text',
        'links' => 'Link list',
        'contact' => 'Contact details',
        'social' => 'Social links',
        'payment_icons' => 'Payment and delivery icons',
        'app_links' => 'Mobile app links',
    ];

    public const SOCIAL = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'tiktok' => 'TikTok', 'x' => 'X (Twitter)', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'whatsapp' => 'WhatsApp'];

    /** outline = theme colour rings; filled = each network's own colour. */
    public const SOCIAL_LOOKS = ['outline' => 'Outline (theme colour)', 'filled' => 'Filled (network colours)'];

    /** App store links: shown as text badges (no store artwork is bundled). */
    public const APP_STORES = ['google_play' => 'Google Play link', 'app_store' => 'App Store link'];

    public const PAYMENT_ICONS = [
        'cod' => 'Cash on delivery', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'rocket' => 'Rocket',
        'visa' => 'Visa', 'mastercard' => 'Mastercard', 'amex' => 'American Express',
        'steadfast' => 'Steadfast', 'pathao' => 'Pathao', 'carrybee' => 'Carrybee',
    ];

    public const MAX_PER_AREA = 6;

    /**
     * @param  array<string, mixed>  $input  area => list of {type, data:{title, ...}} (Filament Builder shape)
     * @return array<string, list<array<string, mixed>>>
     */
    public static function normalise(array $input): array
    {
        $out = [];
        foreach (array_keys(self::AREAS) as $area) {
            $widgets = array_values((array) ($input[$area] ?? []));
            if (count($widgets) > self::MAX_PER_AREA) {
                throw new AppearanceRuleViolation('Use at most '.self::MAX_PER_AREA.' widgets per area.', "widgets.{$area}");
            }
            $out[$area] = [];
            foreach ($widgets as $i => $widget) {
                $out[$area][] = self::widget((array) $widget, "widgets.{$area}.{$i}");
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private static function widget(array $raw, string $field): array
    {
        $type = $raw['type'] ?? null;
        if (! is_string($type) || ! array_key_exists($type, self::TYPES)) {
            throw new AppearanceRuleViolation('Unknown widget type.', $field);
        }
        $data = (array) ($raw['data'] ?? []);
        $title = trim(strip_tags((string) ($data['title'] ?? '')));
        if (mb_strlen($title) > 60) {
            throw new AppearanceRuleViolation('Titles can be up to 60 characters.', "{$field}.title");
        }

        $settings = match ($type) {
            'text' => ['html' => RichText::clean(is_string($data['html'] ?? null) ? $data['html'] : null)],
            'links' => ['links' => self::links((array) ($data['links'] ?? []), "{$field}.links")],
            'contact' => self::contact($data, $field),
            'social' => self::social($data, $field),
            'payment_icons' => ['icons' => array_values(array_intersect(array_keys(self::PAYMENT_ICONS), (array) ($data['icons'] ?? [])))],
            'app_links' => self::appLinks($data, $field),
        };

        return ['type' => $type, 'data' => ['title' => $title === '' ? null : $title] + $settings];
    }

    /**
     * @param  array<int, mixed>  $links
     * @return list<array{label: string, url: string}>
     */
    private static function links(array $links, string $field): array
    {
        if (count($links) > 15) {
            throw new AppearanceRuleViolation('Use at most 15 links.', $field);
        }
        $out = [];
        foreach (array_values($links) as $i => $link) {
            $label = trim(strip_tags((string) ($link['label'] ?? '')));
            if ($label === '' || mb_strlen($label) > 60) {
                throw new AppearanceRuleViolation('Each link needs a label (up to 60 characters).', "{$field}.{$i}.label");
            }
            if (! SafeUrl::isValid($link['url'] ?? null)) {
                throw new AppearanceRuleViolation('Enter a link starting with /, https://, mailto: or tel:.', "{$field}.{$i}.url");
            }
            $out[] = ['label' => $label, 'url' => trim((string) $link['url'])];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private static function contact(array $data, string $field): array
    {
        $phone = trim((string) ($data['phone'] ?? ''));
        if ($phone !== '' && BangladeshPhone::normalize($phone) === null && preg_match('/^\+?[0-9 \-]{6,20}$/', $phone) !== 1) {
            throw new AppearanceRuleViolation('Enter a valid phone number.', "{$field}.phone");
        }
        $email = trim((string) ($data['email'] ?? ''));
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new AppearanceRuleViolation('Enter a valid email address.', "{$field}.email");
        }
        $out = ['phone' => $phone ?: null, 'email' => $email ?: null];
        foreach (['address' => 300, 'hours' => 120] as $key => $max) {
            $value = trim(strip_tags((string) ($data[$key] ?? '')));
            if (mb_strlen($value) > $max) {
                throw new AppearanceRuleViolation("Use up to {$max} characters.", "{$field}.{$key}");
            }
            $out[$key] = $value === '' ? null : $value;
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private static function social(array $data, string $field): array
    {
        $out = [];
        foreach (array_keys(self::SOCIAL) as $key) {
            $url = trim((string) ($data[$key] ?? ''));
            if ($url !== '' && ! SafeUrl::isHttps($url)) {
                throw new AppearanceRuleViolation('Social links must start with https://.', "{$field}.{$key}");
            }
            $out[$key] = $url === '' ? null : $url;
        }
        $look = $data['look'] ?? 'outline';
        $out['look'] = is_string($look) && array_key_exists($look, self::SOCIAL_LOOKS) ? $look : 'outline';

        return $out;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private static function appLinks(array $data, string $field): array
    {
        $text = trim(strip_tags((string) ($data['text'] ?? '')));
        if (mb_strlen($text) > 160) {
            throw new AppearanceRuleViolation('Use up to 160 characters.', "{$field}.text");
        }
        $out = ['text' => $text === '' ? null : $text];
        foreach (array_keys(self::APP_STORES) as $key) {
            $url = trim((string) ($data[$key] ?? ''));
            if ($url !== '' && ! SafeUrl::isHttps($url)) {
                throw new AppearanceRuleViolation('App links must start with https://.', "{$field}.{$key}");
            }
            $out[$key] = $url === '' ? null : $url;
        }
        if ($out['google_play'] === null && $out['app_store'] === null) {
            throw new AppearanceRuleViolation('Add at least one app link.', "{$field}.google_play");
        }

        return $out;
    }
}
