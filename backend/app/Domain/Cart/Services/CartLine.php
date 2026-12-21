<?php

namespace App\Domain\Cart\Services;

use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Models\ProductVariant;

final readonly class CartLine
{
    /**
     * @param  list<string>  $notices  price_changed, unavailable, quantity_over_limit
     * @param  int  $discount  this line's share of the coupon discount (VAT is on lineTotal − discount)
     */
    public function __construct(
        public CartItem $item,
        public ProductVariant $variant,
        public int $quantity,
        public int $unitPrice,
        public int $lineTotal,
        public int $vatRateBp,
        public int $vatAmount,
        public bool $available,
        public array $notices,
        public int $discount = 0,
    ) {}
}
