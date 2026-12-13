<?php

namespace App\Domain\Cart\Services;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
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
    ) {}

    public function quote(Cart $cart, ?string $district = null, ?string $policeStation = null, ?int $shippingMethodId = null): CartQuote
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

        $shippingQuote = null;
        $selected = null;
        if ($district !== null && $classByProduct !== []) {
            $shippingQuote = $this->shipping->quote($district, $policeStation, array_values($classByProduct), $subtotal);
            if ($shippingMethodId !== null) {
                $selected = $shippingQuote->option($shippingMethodId)
                    ?? throw ValidationException::withMessages(['shipping_method_id' => 'This delivery option is not available for your address or order. Please choose again.']);
            }
        }

        return new CartQuote($lines, $subtotal, $vatTotal, $shippingQuote, $selected, $maxQty);
    }
}
