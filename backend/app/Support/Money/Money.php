<?php

namespace App\Support\Money;

use InvalidArgumentException;

/**
 * Money is stored as integer paisa (1 taka = 100 paisa). Never use floats.
 */
final class Money
{
    /**
     * "1,250.50" / "1250.5" / "1250" → 125050 / 125050 / 125000.
     *
     * @throws InvalidArgumentException on anything that is not a non-negative amount with ≤ 2 decimals
     */
    public static function parse(string|int $amount): int
    {
        if (is_int($amount)) {
            if ($amount < 0) {
                throw new InvalidArgumentException('Amount cannot be negative.');
            }

            return $amount * 100;
        }

        $clean = str_replace([',', ' ', (string) config('store.currency_symbol')], '', trim($amount));
        if (preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/', $clean, $m) !== 1) {
            throw new InvalidArgumentException("\"{$amount}\" is not a valid amount.");
        }

        return ((int) $m[1]) * 100 + (int) str_pad($m[2] ?? '0', 2, '0');
    }

    /** 125050 → "1250.50" (for form inputs). */
    public static function toDecimal(int $paisa): string
    {
        return intdiv($paisa, 100).'.'.str_pad((string) ($paisa % 100), 2, '0', STR_PAD_LEFT);
    }

    /** 125000 → "৳1,250"; 125050 → "৳1,250.50" (symbol from config/store.php). */
    public static function format(int $paisa): string
    {
        $taka = number_format(intdiv($paisa, 100));
        $fraction = $paisa % 100;

        return config('store.currency_symbol').$taka.($fraction === 0 ? '' : '.'.str_pad((string) $fraction, 2, '0', STR_PAD_LEFT));
    }

    /**
     * API shape from docs/API_CONTRACT.md §1.1.
     *
     * @return array{amount: int, currency: string, formatted: string}
     */
    public static function toArray(int $paisa): array
    {
        return ['amount' => $paisa, 'currency' => (string) config('store.currency'), 'formatted' => self::format($paisa)];
    }
}
