<?php

namespace App\Domain\Cart\Services;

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
    ) {}

    public function shippingAmount(): ?int
    {
        return $this->selectedShipping?->cost;
    }

    public function total(): int
    {
        return $this->subtotal + $this->vat + ($this->shippingAmount() ?? 0);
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
