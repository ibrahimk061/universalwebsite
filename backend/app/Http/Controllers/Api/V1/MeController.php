<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\UpdateProfileRequest;
use App\Http\Resources\Api\V1\CustomerResource;
use App\Models\User;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function show(Request $request): CustomerResource
    {
        return new CustomerResource($this->customer($request));
    }

    public function update(UpdateProfileRequest $request): CustomerResource
    {
        $user = $this->customer($request);
        $data = $request->validated();

        if (array_key_exists('name', $data)) {
            $user->name = $data['name'];
        }

        if (array_key_exists('email', $data) && $data['email'] !== $user->email) {
            $user->email = $data['email'];
            $user->email_verified_at = null;
        }

        $user->save();

        return new CustomerResource($user);
    }

    private function customer(Request $request): User
    {
        /** @var User $user guaranteed by auth:sanctum + EnsureActiveCustomer */
        $user = $request->user();

        return $user;
    }
}
