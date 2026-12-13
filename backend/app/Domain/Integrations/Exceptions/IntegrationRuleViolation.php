<?php

namespace App\Domain\Integrations\Exceptions;

use RuntimeException;

final class IntegrationRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'integration')
    {
        parent::__construct($message);
    }
}
