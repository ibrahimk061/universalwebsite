<?php

namespace App\Domain\Catalog\Enums;

enum AttributeDisplay: string
{
    case Select = 'select';
    case Swatch = 'swatch';
    case Text = 'text';
    case Number = 'number';

    public function label(): string
    {
        return match ($this) {
            self::Select => 'Dropdown / buttons',
            self::Swatch => 'Colour swatch',
            self::Text => 'Text',
            self::Number => 'Number',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
