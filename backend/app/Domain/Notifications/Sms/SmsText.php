<?php

namespace App\Domain\Notifications\Sms;

/** Helpers for SMS message text. */
final class SmsText
{
    /** Anything outside 7-bit ASCII (e.g. Bangla) needs unicode SMS. */
    public static function isUnicode(string $text): bool
    {
        return preg_match('/[^\x00-\x7F]/', $text) === 1;
    }

    /** Parts the message will take (160/153 for plain text, 70/67 for unicode). */
    public static function parts(string $text): int
    {
        $length = mb_strlen($text);
        [$single, $multi] = self::isUnicode($text) ? [70, 67] : [160, 153];

        return $length <= $single ? 1 : (int) ceil($length / $multi);
    }
}
