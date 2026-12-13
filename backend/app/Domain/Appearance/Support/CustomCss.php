<?php

namespace App\Domain\Appearance\Support;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;

/**
 * Owner-only custom CSS (docs/THEME_SYSTEM.md §4). Refused, not silently
 * changed, so the owner sees exactly what was wrong.
 */
final class CustomCss
{
    public const MAX_BYTES = 20_000;

    public static function validate(?string $css): ?string
    {
        $css = $css === null ? '' : trim(str_replace("\0", '', $css));
        if ($css === '') {
            return null;
        }
        if (strlen($css) > self::MAX_BYTES) {
            throw new AppearanceRuleViolation('Custom CSS can be up to 20 KB.', 'custom_css');
        }

        $checks = [
            '/<\s*\/?\s*(style|script)/i' => 'HTML tags are not allowed in custom CSS.',
            '/@import/i' => '@import is not allowed. Fonts are chosen on the Design page.',
            '/expression\s*\(/i' => 'expression() is not allowed.',
            '/(javascript|vbscript)\s*:/i' => 'Script URLs are not allowed.',
            '/behaviou?r\s*:|-moz-binding/i' => 'behavior and -moz-binding are not allowed.',
            '/\\\\[0-9a-f]{1,6}/i' => 'Escaped characters are not allowed in custom CSS.',
        ];
        foreach ($checks as $pattern => $message) {
            if (preg_match($pattern, $css) === 1) {
                throw new AppearanceRuleViolation($message, 'custom_css');
            }
        }

        // url() may only point at https:// or a site-relative path.
        preg_match_all('/url\(\s*([\'"]?)(.*?)\1\s*\)/i', $css, $matches);
        foreach ($matches[2] as $url) {
            if (! preg_match('#^(https://|/(?!/))#i', trim($url))) {
                throw new AppearanceRuleViolation('url() must start with https:// or /.', 'custom_css');
            }
        }

        return $css;
    }
}
