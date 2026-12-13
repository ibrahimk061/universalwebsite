<?php

namespace App\Domain\Appearance\Exceptions;

use RuntimeException;

final class AppearanceRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'appearance')
    {
        parent::__construct($message);
    }
}
