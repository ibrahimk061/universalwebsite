<?php

namespace App\Domain\Orders\Exceptions;

use RuntimeException;

final class OrderRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'order')
    {
        parent::__construct($message);
    }
}
