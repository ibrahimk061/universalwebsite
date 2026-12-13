<?php

namespace App\Http\Requests\Api\V1\Auth;

use App\Domain\Customers\CustomerPasswordRule;
use App\Domain\Customers\Rules\BangladeshMobile;
use App\Support\Phone\BangladeshPhone;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $phone = $this->input('phone');
        $email = $this->input('email');

        $this->merge([
            // Normalise first so "01712..." and "+8801712..." hit the same unique check.
            'phone' => is_string($phone) ? (BangladeshPhone::normalize($phone) ?? $phone) : $phone,
            'email' => is_string($email) && trim($email) !== '' ? mb_strtolower(trim($email)) : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', new BangladeshMobile, Rule::unique('users', 'phone')],
            'email' => ['nullable', 'string', 'email:rfc', 'max:191', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'max:128', 'confirmed', CustomerPasswordRule::make()],
            'device_name' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'phone.unique' => 'An account with this phone number already exists. Please sign in.',
            'email.unique' => 'An account with this email already exists. Please sign in.',
        ];
    }
}
