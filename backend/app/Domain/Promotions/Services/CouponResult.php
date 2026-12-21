<?php

namespace App\Domain\Promotions\Services;

use App\Domain\Promotions\Models\Coupon;

/** A coupon that applies to a cart. Amounts are paisa. */
final readonly class CouponResult
{
    /**
     * @param  array<int, int>  $lineDiscounts  cart line index => discount (sums to $discount)
     */
    public function __construct(
        public Coupon $coupon,
        public int $discount,
        public array $lineDiscounts,
        public bool $freeShipping,
    ) {}
}
