<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Orders\Models\Order;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Me\UpdateProfileRequest;
use App\Http\Resources\Api\V1\CustomerResource;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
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

    /**
     * GET /me/orders: the customer's own orders, newest first (10 per page).
     * Only orders placed while signed in are linked; guest orders with the
     * same phone are not, because the phone number is not verified (D-4).
     */
    public function orders(Request $request): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:1000']]);
        $page = Order::query()
            ->where('user_id', $this->customer($request)->id)
            ->withCount('items')
            ->orderByDesc('placed_at')->orderByDesc('id')
            ->paginate(10, ['id', 'reference', 'status', 'placed_at', 'grand_total_amount'], 'page', $request->integer('page', 1));

        return response()->json([
            'data' => $page->getCollection()->map(fn (Order $o) => [
                'reference' => $o->reference,
                'status' => $o->status->value,
                'placed_at' => $o->placed_at->toIso8601String(),
                'item_count' => (int) $o->items_count,
                'total' => Money::toArray($o->grand_total_amount),
                'can_cancel' => $o->status->value === 'pending',
            ])->values(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    private function customer(Request $request): User
    {
        /** @var User $user guaranteed by auth:sanctum + EnsureActiveCustomer */
        $user = $request->user();

        return $user;
    }
}
