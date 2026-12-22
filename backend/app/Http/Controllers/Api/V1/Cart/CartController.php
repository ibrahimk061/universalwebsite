<?php

namespace App\Http\Controllers\Api\V1\Cart;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Services\CartLine;
use App\Domain\Cart\Services\CartQuote;
use App\Domain\Cart\Services\CartQuoter;
use App\Domain\Cart\Services\CartService;
use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\LinkedProducts;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Shipping\Services\BangladeshGeo;
use App\Domain\Shipping\Services\ShippingOption;
use App\Http\Controllers\Concerns\ResolvesOptionalCustomer;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\ProductPayload;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Cart (docs/API_CONTRACT.md §4). Guests use X-Cart-Token; signed-in
 * customers may also send a Bearer token, and their guest cart is merged.
 * Every response recomputes totals on the server.
 */
class CartController extends Controller
{
    use ResolvesOptionalCustomer;

    public const TOKEN_HEADER = 'X-Cart-Token';

    public function __construct(
        private readonly CartService $carts,
        private readonly CartQuoter $quoter,
        private readonly LinkedProducts $linked,
    ) {}

    public function store(Request $request): JsonResponse
    {
        [$cart, $token] = $this->carts->findOrCreate($this->customer($request), $this->token($request));

        return $this->respond($cart, $this->quoter->quote($cart), $token, $token !== null ? 201 : 200);
    }

    public function show(Request $request): JsonResponse
    {
        $cart = $this->carts->find($this->customer($request), $this->token($request));

        return $cart === null ? $this->empty() : $this->respond($cart, $this->quoter->quote($cart));
    }

    public function addItem(Request $request): JsonResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
        ]);
        [$cart, $token] = $this->carts->findOrCreate($this->customer($request), $this->token($request));
        $this->carts->add($cart, (int) $data['variant_id'], (int) $data['quantity']);

        return $this->respond($cart, $this->quoter->quote($cart), $token, 201);
    }

    public function updateItem(Request $request, int $item): JsonResponse
    {
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:999']]);
        $cart = $this->existing($request);
        $this->carts->update($cart, $item, (int) $data['quantity']);

        return $this->respond($cart, $this->quoter->quote($cart));
    }

    public function removeItem(Request $request, int $item): JsonResponse
    {
        $cart = $this->existing($request);
        $this->carts->remove($cart, $item);

        return $this->respond($cart, $this->quoter->quote($cart));
    }

    /** Apply a coupon (D-7: one per cart; it replaces any earlier one). Throttled: "coupons". */
    public function applyCoupon(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);
        $cart = $this->existing($request);
        $code = Coupon::normaliseCode((string) $data['code']);
        $previous = $cart->coupon_code;
        $cart->coupon_code = $code;
        $quote = $this->quoter->quote($cart, phone: $this->customer($request)?->phone);
        if ($quote->couponError !== null || $quote->lines === []) {
            $cart->coupon_code = $previous;
            throw ValidationException::withMessages(['code' => $quote->couponError ?? 'Add something to your cart first.']);
        }
        $cart->save();

        return $this->respond($cart, $quote);
    }

    public function removeCoupon(Request $request): JsonResponse
    {
        $cart = $this->existing($request);
        $cart->coupon_code = null;
        $cart->save();

        return $this->respond($cart, $this->quoter->quote($cart));
    }

    /** Full quote for checkout: address and chosen delivery option. */
    public function validateCart(Request $request): JsonResponse
    {
        $data = $request->validate([
            'district' => ['nullable', 'string', 'max:64'],
            'police_station' => ['nullable', 'string', 'max:64'],
            'shipping_method_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $cart = $this->existing($request);

        $district = null;
        $station = null;
        if (filled($data['district'] ?? null)) {
            $district = BangladeshGeo::district((string) $data['district'])
                ?? throw ValidationException::withMessages(['district' => 'Choose a district from the list.']);
            if (filled($data['police_station'] ?? null)) {
                $station = BangladeshGeo::policeStation($district, (string) $data['police_station'])
                    ?? throw ValidationException::withMessages(['police_station' => 'Choose a police station from the list.']);
            }
        }
        $methodId = isset($data['shipping_method_id']) ? (int) $data['shipping_method_id'] : null;
        if ($methodId !== null && $district === null) {
            throw ValidationException::withMessages(['district' => 'Choose a district first.']);
        }

        return $this->respond($cart, $this->quoter->quote($cart, $district, $station, $methodId, $this->customer($request)?->phone));
    }

    /**
     * The cart's coupon: applied with its discount, or kept but not applying
     * (with the reason) when the cart changed and it no longer qualifies.
     *
     * @return array<string, mixed>|null
     */
    public static function couponPayload(CartQuote $quote): ?array
    {
        if ($quote->couponCode === null) {
            return null;
        }

        return [
            'code' => $quote->couponCode,
            'applied' => $quote->coupon !== null,
            'message' => $quote->couponError,
            'description' => $quote->coupon?->coupon->description,
            'discount' => Money::toArray($quote->discount()),
            'free_shipping' => (bool) $quote->coupon?->freeShipping,
        ];
    }

    private function existing(Request $request): Cart
    {
        return $this->carts->find($this->customer($request), $this->token($request))
            ?? abort(404, 'Cart not found.');
    }

    private function customer(Request $request): ?User
    {
        return $this->optionalCustomer($request);
    }

    public static function cartToken(Request $request): ?string
    {
        $token = $request->header(self::TOKEN_HEADER);

        return is_string($token) && $token !== '' ? $token : null;
    }

    private function token(Request $request): ?string
    {
        return self::cartToken($request);
    }

    private function empty(): JsonResponse
    {
        return response()->json(['data' => [
            'token' => null, 'items' => [], 'coupon' => null,
            'totals' => ['subtotal' => Money::toArray(0), 'vat' => Money::toArray(0), 'discount' => Money::toArray(0), 'shipping' => null, 'total' => Money::toArray(0)],
            'shipping_options' => null, 'valid_for_checkout' => false, 'cross_sells' => [],
        ]]);
    }

    private function respond(Cart $cart, CartQuote $quote, ?string $newToken = null, int $status = 200): JsonResponse
    {
        return response()->json(['data' => [
            // Only returned when a guest cart is created; store it and send it back as X-Cart-Token.
            'token' => $newToken,
            'items' => array_map(fn (CartLine $line) => [
                'id' => $line->item->id,
                'variant_id' => $line->variant->id,
                'product_name' => $line->variant->product->name,
                'product_url' => $line->variant->product->url(),
                'variant_label' => $line->variant->attributeValues->pluck('label')->implode(' / ') ?: null,
                'sku' => $line->variant->sku,
                'image' => ProductPayload::image(
                    $line->variant->product->images->firstWhere('variant_id', $line->variant->id) ?? $line->variant->product->images->first(),
                    $line->variant->product->name,
                ),
                'quantity' => $line->quantity,
                'unit_price' => Money::toArray($line->unitPrice),
                'line_total' => Money::toArray($line->lineTotal),
                'discount' => Money::toArray($line->discount),
                'vat_rate' => rtrim(rtrim(number_format($line->vatRateBp / 100, 2, '.', ''), '0'), '.'),
                'availability' => $line->available ? 'in_stock' : 'unavailable',
                'max_qty' => $quote->maxQty,
                'notices' => $line->notices,
            ], $quote->lines),
            'coupon' => self::couponPayload($quote),
            'totals' => [
                'subtotal' => Money::toArray($quote->subtotal),
                'vat' => Money::toArray($quote->vat),
                'discount' => Money::toArray($quote->discount()),
                'shipping' => $quote->shippingAmount() === null ? null : Money::toArray($quote->shippingAmount()),
                'total' => Money::toArray($quote->total()),
            ],
            'shipping_options' => $quote->shipping === null ? null : array_map(fn (ShippingOption $o) => [
                'id' => $o->methodId, 'type' => $o->type->value, 'title' => $o->title, 'cost' => Money::toArray($o->cost),
                'selected' => $quote->selectedShipping?->methodId === $o->methodId,
            ], $quote->shipping->options),
            'valid_for_checkout' => $quote->validForCheckout(),
            // Staff-chosen cross-sells of the products in the cart, minus what is already there.
            'cross_sells' => array_map(fn (Product $p) => ProductPayload::card($p), $this->linked->for(
                array_values(array_unique(array_map(fn (CartLine $l) => $l->variant->product_id, $quote->lines))),
                ProductLinkType::CrossSell,
                limit: 4,
            )),
        ]], $status);
    }
}
