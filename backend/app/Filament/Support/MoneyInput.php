<?php

namespace App\Filament\Support;

use App\Support\Money\Money;
use Filament\Forms\Components\TextInput;

/**
 * Amount typed in taka ("1250.50"); the page converts it to paisa with
 * Money::parse before calling a service. Never a float.
 */
final class MoneyInput
{
    public const PATTERN = '/^\d{1,3}(,?\d{3})*(\.\d{1,2})?$/';

    public static function make(string $name, string $label): TextInput
    {
        return TextInput::make($name)->label($label)
            ->prefix((string) config('store.currency_symbol'))
            ->regex(self::PATTERN)
            ->validationMessages(['regex' => 'Enter an amount like 1250 or 1250.50.'])
            ->formatStateUsing(fn ($state) => is_int($state) ? Money::toDecimal($state) : $state);
    }

    public static function toPaisa(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : Money::parse((string) $value);
    }
}
