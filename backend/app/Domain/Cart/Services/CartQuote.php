<?php

namespace App\Domain\Cart\Services;

use App\Domain\Promotions\Services\CouponResult;
use App\Domain\Shipping\Services\ShippingOption;
use App\Domain\Shipping\Services\ShippingQuote;

/** Server-computed totals for a cart. All amounts are paisa. */
final readonly class CartQuote
{
    /**
     * @param  list<CartLine>  $lines
     */
    public function __construct(
        public array $lines,
        public int $subtotal,
        public int $vat,
        public ?ShippingQuote $shipping,
        public ?ShippingOption $selectedShipping,
        public int $maxQty,
        public ?string $couponCode = null,
        public ?CouponResult $coupon = null,
        public ?string $couponError = null,
    ) {}

    public function discount(): int
    {
        return $this->coupon->discount ?? 0;
    }

    /** Free delivery from a coupon makes the chosen option cost nothing. */
    public function shippingAmount(): ?int
    {
        if ($this->selectedShipping === null) {
            return null;
        }

        return $this->coupon?->freeShipping ? 0 : $this->selectedShipping->cost;
    }

    /** VAT is already on the discounted prices (D-7), so: subtotal − discount + VAT + delivery. */
    public function total(): int
    {
        return $this->subtotal - $this->discount() + $this->vat + ($this->shippingAmount() ?? 0);
    }

    public function allAvailable(): bool
    {
        foreach ($this->lines as $line) {
            if (! $line->available || in_array('quantity_over_limit', $line->notices, true)) {
                return false;
            }
        }

        return true;
    }

    public function validForCheckout(): bool
    {
        return $this->lines !== [] && $this->allAvailable();
    }
}
