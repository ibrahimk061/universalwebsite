<?php

namespace App\Domain\Catalog\Enums;

enum ProductType: string
{
    case Simple = 'simple';
    case Variable = 'variable';
    case Bundle = 'bundle';

    public function label(): string
    {
        return match ($this) {
            self::Simple => 'Simple product',
            self::Variable => 'Product with variants (size, colour …)',
            self::Bundle => 'Bundle / gift set',
        };
    }
}
