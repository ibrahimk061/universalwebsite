<?php

namespace App\Filament\Support;

use App\Domain\Routing\Services\SlugRegistry;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

/**
 * A name input that fills an empty slug input on blur, plus the slug input.
 */
final class SlugField
{
    public static function source(string $name, string $label = 'Name', string $slugField = 'slug'): TextInput
    {
        return TextInput::make($name)->label($label)->required()->maxLength(120)
            ->live(onBlur: true)
            ->afterStateUpdated(function (Get $get, Set $set, ?string $state) use ($slugField) {
                if (blank($get($slugField))) {
                    $set($slugField, SlugRegistry::suggest((string) $state));
                }
            });
    }

    public static function slug(string $name = 'slug'): TextInput
    {
        return TextInput::make($name)->label('Slug')->required()
            ->maxLength(SlugRegistry::MAX_LENGTH)
            ->regex(SlugRegistry::PATTERN)
            ->helperText('Lowercase English letters, numbers and hyphens. Used in filter links.');
    }
}
