<?php

namespace App\Domain\Shipping\Exceptions;

use RuntimeException;

final class ShippingRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'shipping')
    {
        parent::__construct($message);
    }
}
