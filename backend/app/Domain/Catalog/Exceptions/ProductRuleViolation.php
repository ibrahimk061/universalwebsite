<?php

namespace App\Domain\Catalog\Exceptions;

use RuntimeException;

/** A product change broke a catalog rule. `field` names the input to blame. */
final class ProductRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }
}
