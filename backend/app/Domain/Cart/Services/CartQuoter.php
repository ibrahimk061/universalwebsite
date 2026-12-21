<?php

namespace App\Domain\Cart\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Promotions\Exceptions\CouponRuleViolation;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Services\CouponCalculator;
use App\Domain\Settings\Services\BusinessSettings;
use App\Domain\Shipping\Services\ShippingCalculator;
use App\Domain\Tax\Services\VatService;
use Illuminate\Validation\ValidationException;

/**
 * Recomputes every cart amount from the database: current prices, the
 * product's VAT rate (D-12, VAT-exclusive prices), and the delivery charge
 * for the chosen address and option (D-5). Unavailable lines are shown but
 * left out of the totals and block checkout.
 */
final class CartQuoter
{
    public function __construct(
        private readonly VatService $vat,
        private readonly ShippingCalculator $shipping,
        private readonly BusinessSettings $settings,
        private readonly CouponCalculator $coupons,
    ) {}

    /**
     * @param  string|null  $phone  E.164, when known (signed-in customer or checkout): enables the per-customer coupon limit
     */
    public function quote(Cart $cart, ?string $district = null, ?string $policeStation = null, ?int $shippingMethodId = null, ?string $phone = null): CartQuote
    {
        $maxQty = $this->settings->maxQtyPerLine();
        $items = $cart->items()->with([
            'variant.product.images.media', 'variant.product.vatRate', 'variant.attributeValues.attribute',
        ])->get();

        $lines = [];
        $subtotal = 0;
        $vatTotal = 0;
        $rates = [];
        $classByProduct = [];

        foreach ($items as $item) {
            /** @var CartItem $item */
            $variant = $item->variant;
            /** @var Product $product */
            $product = $variant->product;
            $available = $variant->isPurchasable() && $product->status === ProductStatus::Active;
            $unit = $variant->currentPrice();
            $lineTotal = $unit * $item->quantity;
            $rates[$product->id] ??= $this->vat->rateFor($product)->rate_bp ?? 0;
            $vatAmount = VatService::vatOn($lineTotal, $rates[$product->id]);

            $notices = [];
            if ($unit !== $item->added_unit_price) {
                $notices[] = 'price_changed';
            }
            if (! $available) {
                $notices[] = 'unavailable';
            }
            if ($item->quantity > $maxQty) {
                $notices[] = 'quantity_over_limit';
            }

            if ($available) {
                $subtotal += $lineTotal;
                $vatTotal += $vatAmount;
                $classByProduct[$product->id] = $product->shipping_class_id;
            }
            $lines[] = new CartLine($item, $variant, $item->quantity, $unit, $lineTotal, $rates[$product->id], $available ? $vatAmount : 0, $available, $notices);
        }

        // Coupon (D-7): the discount is shared over matching lines; VAT is charged after it.
        $coupon = null;
        $couponError = null;
        if ($cart->coupon_code !== null && $lines !== []) {
            $model = Coupon::query()->where('code', $cart->coupon_code)->first();
            try {
                $coupon = $model === null
                    ? throw new CouponRuleViolation('This coupon code is not valid.')
                    : $this->coupons->evaluate($model, $lines, $subtotal, $phone);
            } catch (CouponRuleViolation $e) {
                $couponError = $e->getMessage();
            }
        }
        if ($coupon !== null) {
            $vatTotal = 0;
            foreach ($lines as $i => $line) {
                $share = $coupon->lineDiscounts[$i] ?? 0;
                $vatAmount = $line->available ? VatService::vatOn($line->lineTotal - $share, $line->vatRateBp) : 0;
                $vatTotal += $vatAmount;
                $lines[$i] = new CartLine($line->item, $line->variant, $line->quantity, $line->unitPrice, $line->lineTotal, $line->vatRateBp, $vatAmount, $line->available, $line->notices, $share);
            }
        }

        $shippingQuote = null;
        $selected = null;
        if ($district !== null && $classByProduct !== []) {
            $shippingQuote = $this->shipping->quote($district, $policeStation, array_values($classByProduct), $subtotal);
            if ($shippingMethodId !== null) {
                $selected = $shippingQuote->option($shippingMethodId)
                    ?? throw ValidationException::withMessages(['shipping_method_id' => 'This delivery option is not available for your address or order. Please choose again.']);
            }
        }

        return new CartQuote($lines, $subtotal, $vatTotal, $shippingQuote, $selected, $maxQty, $cart->coupon_code, $coupon, $couponError);
    }
}
