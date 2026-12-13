<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Customers\Services\CustomerAuthService;
use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;

/**
 * For endpoints open to guests: a Bearer token is optional, but if one is
 * sent it must be a valid, active customer token (staff tokens get 401).
 */
trait ResolvesOptionalCustomer
{
    protected function optionalCustomer(Request $request): ?User
    {
        if ($request->bearerToken() === null) {
            return null;
        }
        $user = $request->user('sanctum');
        if (! $user instanceof User || $user->is_staff || ! $user->is_active || ! $user->tokenCan(CustomerAuthService::TOKEN_ABILITY)) {
            throw new AuthenticationException;
        }

        return $user;
    }
}
