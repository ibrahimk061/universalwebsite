<?php

namespace App\Domain\Catalog\Exceptions;

use RuntimeException;

/**
 * A category change broke a catalog rule. `field` names the input to blame.
 */
final class CategoryRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }
}
