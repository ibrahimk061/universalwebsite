<?php

namespace App\Domain\Customers\Rules;

use App\Support\Phone\BangladeshPhone;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class BangladeshMobile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! BangladeshPhone::isValid($value)) {
            $fail('Enter a valid Bangladeshi mobile number.');
        }
    }
}
