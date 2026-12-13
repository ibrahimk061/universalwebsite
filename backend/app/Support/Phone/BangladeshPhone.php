<?php

namespace App\Support\Phone;

/**
 * Bangladeshi mobile numbers: 01[3-9] + 8 digits. Stored as E.164 (+8801XXXXXXXXX).
 * Accepts 01XXXXXXXXX, 8801XXXXXXXXX and +8801XXXXXXXXX, with spaces or dashes.
 */
final class BangladeshPhone
{
    public static function normalize(?string $input): ?string
    {
        if ($input === null) {
            return null;
        }

        $digits = preg_replace('/[\s\-()]/', '', $input) ?? '';

        if (preg_match('/^(?:\+?88)?(01[3-9]\d{8})$/', $digits, $m) !== 1) {
            return null;
        }

        return '+88'.$m[1];
    }

    public static function isValid(?string $input): bool
    {
        return self::normalize($input) !== null;
    }
}
