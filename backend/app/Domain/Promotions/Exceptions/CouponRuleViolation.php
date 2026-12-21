<?php

namespace App\Domain\Promotions\Exceptions;

use RuntimeException;

final class CouponRuleViolation extends RuntimeException
{
    public function __construct(string $message, public readonly string $field = 'code')
    {
        parent::__construct($message);
    }
}
