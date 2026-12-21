<?php

namespace App\Domain\Returns\Exceptions;

use RuntimeException;

final class ReturnRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'return')
    {
        parent::__construct($message);
    }
}
