<?php

namespace App\Domain\Settings\Exceptions;

use RuntimeException;

final class SettingsRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'settings')
    {
        parent::__construct($message);
    }
}
