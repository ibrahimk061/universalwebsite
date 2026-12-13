<?php

namespace App\Domain\Customers\Services;

use App\Models\User;
use App\Support\Phone\BangladeshPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Customer accounts on the storefront API (Sanctum bearer tokens).
 * Staff accounts never authenticate here; they use the admin panel.
 */
final class CustomerAuthService
{
    public const TOKEN_ABILITY = 'customer';

    /**
     * Bcrypt hash of a random string, checked when no user matches so a
     * failed login takes the same time whether or not the account exists.
     */
    private const DUMMY_HASH = '$2y$12$bflVLw.FfPWRHrz0jOe6FuwKcKJZLTSgaV1QKitzQHM4EUQQIQ6fa';

    /**
     * @param  array{name: string, phone: string, email?: string|null, password: string}  $data
     * @return array{user: User, token: string}
     */
    public function register(#[SensitiveParameter] array $data, string $deviceName): array
    {
        return DB::transaction(function () use ($data, $deviceName) {
            $user = new User;
            $user->name = $data['name'];
            $user->phone = BangladeshPhone::normalize($data['phone']);
            $user->email = isset($data['email']) && $data['email'] !== '' ? mb_strtolower($data['email']) : null;
            $user->password = $data['password'];
            $user->save();

            return ['user' => $user, 'token' => $this->issueToken($user, $deviceName)];
        });
    }

    /**
     * @return array{user: User, token: string}
     *
     * @throws ValidationException when the credentials are wrong, or the
     *                             account is staff or inactive (same message, no enumeration)
     */
    public function login(string $login, #[SensitiveParameter] string $password, string $deviceName): array
    {
        $user = $this->findByLogin($login);

        $passwordOk = Hash::check($password, $user->password ?? self::DUMMY_HASH);

        if ($user === null || ! $passwordOk || $user->is_staff || ! $user->is_active) {
            throw ValidationException::withMessages([
                'login' => ['These credentials do not match our records.'],
            ]);
        }

        return ['user' => $user, 'token' => $this->issueToken($user, $deviceName)];
    }

    public function findByLogin(string $login): ?User
    {
        $login = trim($login);

        if (str_contains($login, '@')) {
            return User::query()->where('email', mb_strtolower($login))->first();
        }

        $phone = BangladeshPhone::normalize($login);

        return $phone === null ? null : User::query()->where('phone', $phone)->first();
    }

    public function revokeAllTokens(User $user): void
    {
        $user->tokens()->delete();
    }

    private function issueToken(User $user, string $deviceName): string
    {
        return $user->createToken(
            $deviceName,
            [self::TOKEN_ABILITY],
            now()->addMinutes((int) config('sanctum.expiration')),
        )->plainTextToken;
    }
}
