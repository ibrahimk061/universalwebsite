<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Domain\Customers\CustomerPasswordRule;
use Illuminate\Foundation\Http\FormRequest;

class ResetPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'password' => ['required', 'string', 'max:128', 'confirmed', CustomerPasswordRule::make()],
        ];
    }
}
