<?php

namespace App\Domain\Orders\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Services\CartLine;
use App\Domain\Cart\Services\CartQuote;
use App\Domain\Cart\Services\CartQuoter;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\BundleItem;
use App\Domain\Notifications\Services\OrderEmailNotifier;
use App\Domain\Notifications\Services\OrderSmsNotifier;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\BlockedPhone;
use App\Domain\Orders\Models\Order;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Domain\Settings\Services\BusinessSettings;
use App\Models\User;
use App\Support\Api\ApiProblem;
use App\Support\Money\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Places an order from a cart (P1-6, D-4, D-5, D-12). Online orders are
 * placed unpaid; PaymentService then sends the customer to bKash/Nagad.
 *
 * Every amount is recomputed on the server; the client's expected_total
 * is only compared, never used. The order, its item/address snapshots and
 * the first status entry are written in one transaction, then the cart is
 * emptied. Placing an order never changes stock status (D-1/D-2): staff
 * confirm real stock when they phone the customer.
 */
final class OrderPlacementService
{
    /** COD, or an online gateway (PaymentService::GATEWAYS) that staff switched on. */
    public const PAYMENT_METHODS = ['cod', 'bkash', 'nagad'];

    private const REFERENCE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public function __construct(
        private readonly CartQuoter $quoter,
        private readonly BusinessSettings $settings,
    ) {}

    public function place(Cart $cart, ?User $customer, PlaceOrderData $data): PlacedOrder
    {
        if (BlockedPhone::isBlocked($data->phone)) {
            throw new ApiProblem(403, 'phone_blocked', 'We cannot take orders for this phone number. Please contact us for help.');
        }

        // Serialise orders per phone so two parallel requests cannot both pass the open-order limit.
        return Cache::lock('orders:phone:'.$data->phone, 15)->block(10, function () use ($cart, $customer, $data) {
            $this->checkOpenOrderLimit($data->phone);

            return DB::transaction(function () use ($cart, $customer, $data) {
                $locked = Cart::query()->whereKey($cart->id)->lockForUpdate()->first() ?? $cart;
                // Lock the coupon too, so parallel orders can't pass its usage limit together.
                if ($locked->coupon_code !== null) {
                    Coupon::query()->where('code', $locked->coupon_code)->lockForUpdate()->first();
                }
                $quote = $this->quoter->quote($locked, $data->district, $data->policeStation, $data->shippingMethodId, $data->phone);
                $this->assertOrderable($quote, $data);

                $placed = $this->create($quote, $customer, $data);
                $cart->items()->delete();
                Cart::query()->whereKey($cart->id)->update(['coupon_code' => null]);

                return $placed;
            });
        });
    }

    private function checkOpenOrderLimit(string $phone): void
    {
        $max = $this->settings->maxOpenCodOrdersPerPhone();
        $open = Order::query()->where('customer_phone', $phone)
            ->where('payment_method', 'cod')
            ->whereIn('status', Order::OPEN_STATUSES)
            ->count();
        if ($open >= $max) {
            throw new ApiProblem(409, 'too_many_open_orders',
                "This phone number already has {$open} orders in progress. Please wait for them to be delivered, or contact us.",
                ['open_orders' => $open, 'limit' => $max]);
        }
    }

    private function assertOrderable(CartQuote $quote, PlaceOrderData $data): void
    {
        if ($quote->lines === []) {
            throw new ApiProblem(409, 'cart_empty', 'Your cart is empty.');
        }
        if (! $quote->validForCheckout()) {
            $blocked = array_values(array_map(fn (CartLine $l) => $l->variant->id, array_filter(
                $quote->lines,
                fn (CartLine $l) => ! $l->available || in_array('quantity_over_limit', $l->notices, true),
            )));
            throw new ApiProblem(409, 'item_unavailable', 'Some items in your cart are not available. Please review your cart.', ['variant_ids' => $blocked]);
        }
        if ($quote->couponError !== null) {
            // Never drop a coupon silently: the shopper sees why and removes it or changes the cart.
            throw new ApiProblem(409, 'coupon_invalid', $quote->couponError, ['code' => $quote->couponCode]);
        }
        if ($quote->selectedShipping === null) {
            throw new ApiProblem(409, 'shipping_unavailable', 'This delivery option is not available for your address.');
        }
        if ($data->paymentPlan === 'advance' && ($quote->shippingAmount() ?? 0) <= 0) {
            throw new ApiProblem(409, 'advance_unavailable', 'Delivery is free for this order, so there is no delivery charge to pay now. Choose cash on delivery or pay the full amount.');
        }
        if ($quote->total() !== $data->expectedTotal) {
            throw new ApiProblem(409, 'price_changed', 'Prices or delivery charges have changed. Please review the new total.', [
                'totals' => [
                    'subtotal' => Money::toArray($quote->subtotal),
                    'vat' => Money::toArray($quote->vat),
                    'discount' => Money::toArray($quote->discount()),
                    'shipping' => Money::toArray($quote->shippingAmount() ?? 0),
                    'total' => Money::toArray($quote->total()),
                ],
            ]);
        }
    }

    private function create(CartQuote $quote, ?User $customer, PlaceOrderData $data): PlacedOrder
    {
        $token = Str::random(48);
        $order = new Order;
        $order->forceFill([
            'access_token_hash' => Order::hashToken($token),
            'user_id' => $customer?->id,
            'customer_name' => $data->name,
            'customer_phone' => $data->phone,
            'customer_email' => $data->email,
            'status' => OrderStatus::Pending,
            'payment_status' => 'unpaid',
            'fulfilment_status' => 'unfulfilled',
            'payment_method' => $data->paymentMethod,
            'payment_plan' => $data->paymentPlan,
            'paid_amount' => 0,
            'currency' => (string) config('store.currency'),
            'subtotal_amount' => $quote->subtotal,
            'discount_amount' => $quote->discount(),
            'coupon_code' => $quote->coupon?->coupon->code,
            'vat_amount' => $quote->vat,
            'shipping_amount' => $quote->shippingAmount() ?? 0,
            'grand_total_amount' => $quote->total(),
            'shipping_method_id' => $quote->selectedShipping?->methodId,
            'shipping_method_title' => $quote->selectedShipping->title ?? '',
            'shipping_zone_name' => $quote->shipping?->zone?->name,
            'customer_note' => $data->customerNote,
            'ip_address' => $data->ipAddress,
            'user_agent' => $data->userAgent !== null ? Str::limit($data->userAgent, 250, '') : null,
            'placed_at' => now(),
        ]);
        $this->saveWithUniqueReference($order);

        foreach ($quote->lines as $line) {
            $variant = $line->variant;
            $product = $variant->product;
            $order->items()->create([
                'product_id' => $product->id,
                'product_variant_id' => $variant->id,
                'product_name' => $product->name,
                'variant_label' => $variant->attributeValues->pluck('label')->implode(' / ') ?: null,
                'sku' => $variant->sku,
                'attributes' => $variant->attributeValues->isEmpty() ? null
                    : $variant->attributeValues->mapWithKeys(fn ($v) => [$v->attribute->name => $v->label])->all(),
                'unit_price_amount' => $line->unitPrice,
                'quantity' => $line->quantity,
                'discount_amount' => $line->discount,
                'vat_rate_bp' => $line->vatRateBp,
                'vat_amount' => $line->vatAmount,
                'line_total_amount' => $line->lineTotal,
                'bundle_components' => $product->type === ProductType::Bundle ? $this->bundleSnapshot($product->id) : null,
            ]);
        }

        if ($quote->coupon !== null) {
            CouponRedemption::query()->create([
                'coupon_id' => $quote->coupon->coupon->id,
                'order_id' => $order->id,
                'user_id' => $customer?->id,
                'phone' => $data->phone,
                'discount_amount' => $quote->discount(),
            ]);
        }

        $order->address()->create([
            'recipient_name' => $data->name,
            'phone' => $data->phone,
            'district' => $data->district,
            'police_station' => $data->policeStation,
            'address_line' => $data->addressLine,
            'landmark' => $data->landmark,
        ]);
        $order->statusHistory()->create(['field' => 'status', 'from' => null, 'to' => OrderStatus::Pending->value, 'note' => 'Order placed']);
        OrderSmsNotifier::queue($order, 'order_received');
        OrderEmailNotifier::queue($order, 'order_received');
        OrderEmailNotifier::queue($order, OrderEmailNotifier::STAFF_EVENT);

        return new PlacedOrder($order, $token);
    }

    /**
     * @return list<array{sku: string, name: string, quantity: int}>
     */
    private function bundleSnapshot(int $productId): array
    {
        return BundleItem::query()->where('bundle_product_id', $productId)
            ->with('componentVariant.product:id,name')->orderBy('sort_order')->orderBy('id')->get()
            ->map(fn (BundleItem $b) => [
                'sku' => (string) $b->componentVariant?->sku,
                'name' => (string) $b->componentVariant?->product?->name,
                'quantity' => $b->quantity,
            ])->values()->all();
    }

    private function saveWithUniqueReference(Order $order): void
    {
        $prefix = strtoupper((string) config('store.order_prefix', 'ORD'));
        for ($attempt = 1; ; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= self::REFERENCE_ALPHABET[random_int(0, strlen(self::REFERENCE_ALPHABET) - 1)];
            }
            $order->reference = $prefix.'-'.$suffix;
            try {
                DB::transaction(fn () => $order->save());

                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 5) {
                    throw $e;
                }
            }
        }
    }
}
