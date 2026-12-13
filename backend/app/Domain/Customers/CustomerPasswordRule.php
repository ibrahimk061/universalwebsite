<?php

namespace App\Domain\Customers;

use Illuminate\Validation\Rules\Password;

/**
 * Customer password policy: at least 8 characters with letters and numbers;
 * in production also rejects passwords found in known breaches. Staff use the
 * stricter Password::defaults() (12+) set in AppServiceProvider.
 */
final class CustomerPasswordRule
{
    public static function make(): Password
    {
        $rule = Password::min(8)->letters()->numbers();

        return app()->isProduction() ? $rule->uncompromised() : $rule;
    }
}
