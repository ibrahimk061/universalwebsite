<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Domain\Customers\Services\CustomerAuthService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\LoginRequest;
use App\Http\Requests\Api\V1\Auth\RegisterRequest;
use App\Http\Resources\Api\V1\CustomerResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Laravel\Sanctum\PersonalAccessToken;

class CustomerAuthController extends Controller
{
    public function __construct(private readonly CustomerAuthService $auth) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        /** @var array{name: string, phone: string, email?: string|null, password: string} $data */
        $data = $request->safe()->only(['name', 'phone', 'email', 'password']);

        $result = $this->auth->register($data, $this->deviceName($request));

        return $this->tokenResponse($result['user'], $result['token'], 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $result = $this->auth->login(
            $request->string('login')->toString(),
            $request->string('password')->toString(),
            $this->deviceName($request),
        );

        return $this->tokenResponse($result['user'], $result['token'], 200);
    }

    public function logout(Request $request): Response
    {
        $token = $request->user()?->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        return response()->noContent();
    }

    private function tokenResponse(User $user, string $token, int $status): JsonResponse
    {
        return response()->json([
            'data' => [
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_in_minutes' => (int) config('sanctum.expiration'),
                'customer' => new CustomerResource($user),
            ],
        ], $status);
    }

    private function deviceName(Request $request): string
    {
        $name = $request->input('device_name');

        return is_string($name) && $name !== '' ? $name : 'storefront';
    }
}
