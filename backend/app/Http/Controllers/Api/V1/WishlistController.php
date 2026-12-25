<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Wishlist\Services\WishlistService;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProductCardResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in customer's wishlist (docs/API_CONTRACT.md §7). */
class WishlistController extends Controller
{
    public function __construct(private readonly WishlistService $wishlist) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => ProductCardResource::collection($this->wishlist->products($this->customer($request)))->resolve()]);
    }

    public function ids(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->wishlist->ids($this->customer($request))]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['product_id' => ['required', 'integer', 'min:1']]);
        $this->wishlist->add($this->customer($request), (int) $data['product_id']);

        return response()->json(['data' => $this->wishlist->ids($this->customer($request))], 201);
    }

    public function destroy(Request $request, int $product): JsonResponse
    {
        $this->wishlist->remove($this->customer($request), $product);

        return response()->json(['data' => $this->wishlist->ids($this->customer($request))]);
    }

    private function customer(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
