<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Customers\Services\CustomerAuthService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\ForgotPasswordRequest;
use App\Http\Requests\Api\V1\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Email-based reset for customer accounts. Phone/SMS reset waits for an SMS
 * provider (D-4). Staff reset their passwords through the admin panel.
 */
class PasswordResetController extends Controller
{
    public function __construct(private readonly CustomerAuthService $auth) {}

    public function forgot(ForgotPasswordRequest $request): JsonResponse
    {
        // Same response whether or not the account exists (no enumeration).
        Password::broker()->sendResetLink($this->customerCredentials($request->string('email')->toString()));

        return response()->json([
            'data' => ['message' => 'If an account exists for this email, we have sent a password reset link.'],
        ], 202);
    }

    public function reset(ResetPasswordRequest $request): JsonResponse
    {
        $credentials = $this->customerCredentials($request->string('email')->toString()) + [
            'token' => $request->string('token')->toString(),
            'password' => $request->string('password')->toString(),
        ];

        $status = Password::broker()->reset($credentials, function (User $user, string $password) {
            $user->password = $password;
            $user->setRememberToken(Str::random(60));
            $user->save();

            // Sign out every device after a reset.
            $this->auth->revokeAllTokens($user);

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        return response()->json([
            'data' => ['message' => 'Your password has been reset. Please sign in.'],
        ]);
    }

    /**
     * The broker adds every non-password key as a WHERE clause, so staff and
     * inactive accounts are never matched.
     *
     * @return array{email: string, is_staff: bool, is_active: bool}
     */
    private function customerCredentials(string $email): array
    {
        return ['email' => mb_strtolower(trim($email)), 'is_staff' => false, 'is_active' => true];
    }
}
