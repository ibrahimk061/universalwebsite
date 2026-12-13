<?php

namespace App\Domain\Appearance\Support;

/**
 * Links staff type into menus, widgets and sections. Only site-relative
 * paths, http(s), mailto:, tel: and #anchors; never javascript:, data: or
 * protocol-relative (//host) URLs.
 */
final class SafeUrl
{
    public const MAX_LENGTH = 500;

    public static function isValid(mixed $url): bool
    {
        if (! is_string($url)) {
            return false;
        }
        $url = trim($url);
        if ($url === '' || strlen($url) > self::MAX_LENGTH || preg_match('/[\s<>"\x00-\x1f]/', $url) === 1) {
            return false;
        }
        if (str_starts_with($url, '#')) {
            return true;
        }
        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//') && ! str_starts_with($url, '/\\');
        }
        if (preg_match('/^(mailto|tel):[^\/]/i', $url) === 1) {
            return true;
        }
        if (preg_match('#^https?://#i', $url) !== 1) {
            return false;
        }
        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) && $host !== '' && filter_var($url, FILTER_VALIDATE_URL) !== false;
    }

    public static function isHttps(mixed $url): bool
    {
        return self::isValid($url) && str_starts_with(strtolower(trim((string) $url)), 'https://');
    }
}
