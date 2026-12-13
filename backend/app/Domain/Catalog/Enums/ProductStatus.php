<?php

namespace App\Domain\Catalog\Enums;

enum ProductStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft (hidden)',
            self::Active => 'Published',
            self::Archived => 'Archived (hidden)',
        };
    }
}
