<?php

namespace App\Support\Html;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Allow-list sanitiser for admin-written rich text (docs/ARCHITECTURE.md §5.1).
 * Runs on save and again on API output. Headings start at H2: the page's
 * only H1 is the category/product name.
 */
final class RichText
{
    private const ELEMENTS = [
        'p' => [], 'br' => [], 'h2' => [], 'h3' => [], 'h4' => [],
        'strong' => [], 'em' => [], 'ul' => [], 'ol' => [], 'li' => [],
        'a' => ['href', 'title'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [],
        'th' => ['colspan', 'rowspan', 'scope'], 'td' => ['colspan', 'rowspan'],
        'blockquote' => [],
    ];

    private static ?HtmlSanitizer $sanitizer = null;

    public static function clean(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        // Editors sometimes emit H1; demote it instead of dropping the text.
        $html = preg_replace('#<(/?)h1(\s[^>]*)?>#i', '<$1h2>', $html) ?? '';

        $clean = trim(self::sanitizer()->sanitize($html));

        return self::isBlank($clean) ? null : $clean;
    }

    private static function isBlank(string $html): bool
    {
        return trim(html_entity_decode(strip_tags($html)), " \t\n\r\0\x0B\xC2\xA0") === '';
    }

    private static function sanitizer(): HtmlSanitizer
    {
        if (self::$sanitizer === null) {
            $config = (new HtmlSanitizerConfig)
                ->allowLinkSchemes(['https', 'mailto', 'tel'])
                ->allowRelativeLinks()
                ->forceAttribute('a', 'rel', 'noopener')
                ->withMaxInputLength(200_000);

            foreach (self::ELEMENTS as $element => $attributes) {
                $config = $config->allowElement($element, $attributes);
            }

            self::$sanitizer = new HtmlSanitizer($config);
        }

        return self::$sanitizer;
    }
}
