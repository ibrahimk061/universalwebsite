<?php

namespace App\Domain\Shipping\Services;

use App\Domain\Shipping\Models\ShippingZone;

final readonly class ShippingQuote
{
    /**
     * @param  list<ShippingOption>  $options
     */
    public function __construct(
        public ?ShippingZone $zone,
        public array $options,
    ) {}

    public function option(int $methodId): ?ShippingOption
    {
        foreach ($this->options as $option) {
            if ($option->methodId === $methodId) {
                return $option;
            }
        }

        return null;
    }
}
