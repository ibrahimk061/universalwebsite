<?php

namespace App\Domain\Tax\Exceptions;

use RuntimeException;

final class VatRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'vat')
    {
        parent::__construct($message);
    }
}
