<?php

namespace App\Domain\Shipping\Services;

use App\Domain\Shipping\Enums\ShippingMethodType;

final readonly class ShippingOption
{
    public function __construct(
        public int $methodId,
        public ShippingMethodType $type,
        public string $title,
        public int $cost,
    ) {}
}
