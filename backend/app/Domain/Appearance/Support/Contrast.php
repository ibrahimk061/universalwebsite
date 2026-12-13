<?php

namespace App\Domain\Appearance\Support;

/** WCAG 2.x contrast ratio between two #RRGGBB colours. */
final class Contrast
{
    /** AA for normal text. */
    public const AA = 4.5;

    /** AA for large text and UI components. */
    public const AA_LARGE = 3.0;

    public static function isHex(mixed $value): bool
    {
        return is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1;
    }

    public static function ratio(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return round((max($la, $lb) + 0.05) / (min($la, $lb) + 0.05), 2);
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(
            fn (string $pair) => hexdec($pair) / 255,
            str_split(ltrim($hex, '#'), 2),
        );
        $linear = array_map(
            fn (float $c) => $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4,
            $channels,
        );

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
