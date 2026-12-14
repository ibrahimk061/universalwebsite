<?php

namespace App\Domain\Content\Exceptions;

use RuntimeException;

/** A page change broke a rule. `field` names the input to blame. */
final class PageRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }
}
