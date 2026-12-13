<?php

namespace App\Domain\Shipping\Enums;

enum ShippingCalculation: string
{
    /** One charge per order. */
    case PerOrder = 'order';
    /** Base cost plus one charge per shipping class in the cart. */
    case PerClass = 'class';

    public function label(): string
    {
        return match ($this) {
            self::PerOrder => 'Per order',
            self::PerClass => 'Per shipping class',
        };
    }
}
