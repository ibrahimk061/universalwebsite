<?php

namespace App\Domain\Cart\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Settings\Services\BusinessSettings;
use App\Models\User;
use App\Support\Api\ApiProblem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Cart rules: only purchasable variants (active, in stock, product
 * published) can be added; quantity per line is capped by Business
 * settings; a guest cart merges into the customer's cart on sign-in.
 */
final class CartService
{
    public const MAX_LINES = 50;

    public const GUEST_TTL_DAYS = 30;

    public function __construct(private readonly BusinessSettings $settings) {}

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The cart for this caller, or null if none exists yet. A signed-in
     * customer's guest cart (from the token) is merged into their own.
     */
    public function find(?User $customer, ?string $token): ?Cart
    {
        $guest = null;
        if ($token !== null && $token !== '' && strlen($token) <= 128) {
            $guest = Cart::query()->where('token_hash', self::hashToken($token))
                ->whereNull('user_id')
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->first();
        }

        if ($customer === null) {
            return $guest;
        }

        $own = Cart::query()->where('user_id', $customer->id)->first();
        if ($guest === null) {
            return $own;
        }

        return $this->merge($guest, $own ?? $this->createFor($customer));
    }

    /**
     * @return array{0: Cart, 1: string|null} the cart and, for a new guest cart, its token (shown once)
     */
    public function findOrCreate(?User $customer, ?string $token): array
    {
        $cart = $this->find($customer, $token);
        if ($cart !== null) {
            return [$cart, null];
        }
        if ($customer !== null) {
            return [$this->createFor($customer), null];
        }

        $plain = Str::random(48);
        $cart = Cart::query()->create([
            'token_hash' => self::hashToken($plain),
            'expires_at' => now()->addDays(self::GUEST_TTL_DAYS),
        ]);

        return [$cart, $plain];
    }

    public function add(Cart $cart, int $variantId, int $quantity): CartItem
    {
        $variant = $this->purchasable($variantId);

        return DB::transaction(function () use ($cart, $variant, $quantity) {
            /** @var CartItem|null $item */
            $item = $cart->items()->where('product_variant_id', $variant->id)->lockForUpdate()->first();
            if ($item === null && $cart->items()->count() >= self::MAX_LINES) {
                throw ValidationException::withMessages(['variant_id' => 'Your cart is full ('.self::MAX_LINES.' different items).']);
            }
            $total = ($item->quantity ?? 0) + $quantity;
            $this->checkQuantity($total);

            $item ??= new CartItem(['cart_id' => $cart->id, 'product_variant_id' => $variant->id]);
            $item->quantity = $total;
            $item->added_unit_price = $variant->currentPrice();
            $item->save();
            $this->touch($cart);

            return $item;
        });
    }

    public function update(Cart $cart, int $itemId, int $quantity): CartItem
    {
        $item = $cart->items()->whereKey($itemId)->firstOrFail();
        $this->checkQuantity($quantity);
        $item->quantity = $quantity;
        $item->save();
        $this->touch($cart);

        return $item;
    }

    public function remove(Cart $cart, int $itemId): void
    {
        $cart->items()->whereKey($itemId)->firstOrFail()->delete();
        $this->touch($cart);
    }

    private function merge(Cart $guest, Cart $own): Cart
    {
        $max = $this->settings->maxQtyPerLine();

        return DB::transaction(function () use ($guest, $own, $max) {
            foreach ($guest->items()->get() as $line) {
                /** @var CartItem $line */
                $existing = $own->items()->where('product_variant_id', $line->product_variant_id)->first();
                if ($existing !== null) {
                    $existing->quantity = min($max, $existing->quantity + $line->quantity);
                    $existing->save();
                } elseif ($own->items()->count() < self::MAX_LINES) {
                    $own->items()->create([
                        'product_variant_id' => $line->product_variant_id,
                        'quantity' => min($max, $line->quantity),
                        'added_unit_price' => $line->added_unit_price,
                    ]);
                }
            }
            if ($own->coupon_code === null && $guest->coupon_code !== null) {
                $own->coupon_code = $guest->coupon_code;
                $own->save();
            }
            $guest->delete();
            $this->touch($own);

            return $own;
        });
    }

    private function createFor(User $customer): Cart
    {
        return Cart::query()->firstOrCreate(['user_id' => $customer->id]);
    }

    private function purchasable(int $variantId): ProductVariant
    {
        $variant = ProductVariant::query()->with('product:id,status')->find($variantId);
        if ($variant === null || ! $variant->isPurchasable() || $variant->product?->status !== ProductStatus::Active) {
            throw new ApiProblem(409, 'item_unavailable', 'This item is not available right now.', ['variant_id' => $variantId]);
        }

        return $variant;
    }

    private function checkQuantity(int $quantity): void
    {
        $max = $this->settings->maxQtyPerLine();
        if ($quantity < 1 || $quantity > $max) {
            throw ValidationException::withMessages(['quantity' => "You can order between 1 and {$max} of this item."]);
        }
    }

    private function touch(Cart $cart): void
    {
        if ($cart->user_id === null) {
            $cart->expires_at = now()->addDays(self::GUEST_TTL_DAYS);
        }
        $cart->touch();
    }
}
