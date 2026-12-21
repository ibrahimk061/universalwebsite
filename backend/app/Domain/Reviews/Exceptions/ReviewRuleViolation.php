<?php

namespace App\Domain\Reviews\Exceptions;

use RuntimeException;

/** A review broke a rule. `field` names the input to blame. */
final class ReviewRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }
}
