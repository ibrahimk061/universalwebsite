<?php

namespace App\Domain\Catalog\Enums;

/** Manual availability set by staff (owner decision D-1/D-2). No quantities. */
enum StockStatus: string
{
    case InStock = 'in_stock';
    case OutOfStock = 'out_of_stock';

    public function label(): string
    {
        return $this === self::InStock ? 'In stock' : 'Out of stock';
    }
}
