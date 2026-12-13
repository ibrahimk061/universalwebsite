<?php

namespace App\Http\Middleware;

use App\Domain\Customers\Services\CustomerAuthService;
use App\Models\User;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:sanctum on customer routes. Rejects staff accounts,
 * deactivated accounts and tokens without the customer ability.
 */
class EnsureActiveCustomer
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User
            || $user->is_staff
            || ! $user->is_active
            || ! $user->tokenCan(CustomerAuthService::TOKEN_ABILITY)) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
