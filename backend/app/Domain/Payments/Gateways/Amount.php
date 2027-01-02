<?php

namespace App\Domain\Payments\Gateways;

use App\Support\Money\Money;
use InvalidArgumentException;

/** Gateways send money as decimal strings ("1250.00"); we keep paisa integers (CLAUDE.md §10). */
final class Amount
{
    public static function toDecimal(int $paisa): string
    {
        return Money::toDecimal($paisa);
    }

    /** null for anything that is not a plain amount, so a bad answer can never match. */
    public static function toPaisa(mixed $value): ?int
    {
        if (! is_string($value) && ! is_int($value)) {
            return null;
        }
        try {
            return Money::parse(is_string($value) ? trim($value) : $value);
        } catch (InvalidArgumentException) {
            return null;
        }
    }
}
