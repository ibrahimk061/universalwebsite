<?php

namespace App\Domain\Promotions\Services;

use App\Domain\Cart\Services\CartLine;
use App\Domain\Catalog\Models\Category;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Promotions\Exceptions\CouponRuleViolation;
use App\Domain\Promotions\Models\Coupon;
use App\Domain\Promotions\Models\CouponRedemption;
use App\Support\Money\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Coupon rules (D-7, owner 2026-12-21):
 * - one coupon per order; % or fixed; optional maximum discount;
 * - minimum order compares the cart subtotal before VAT and delivery;
 * - scope: whole order, categories (with their subcategories) or products;
 * - items already on sale are left out unless staff allow it per coupon;
 * - total and per-customer limits; a customer is their phone number;
 *   cancelled orders don't count towards either limit;
 * - free delivery can come with the coupon.
 * The discount is shared across the matching lines (largest remainder),
 * so each order item stores its own share and VAT is charged on the
 * price after discount.
 */
final class CouponCalculator
{
    /**
     * @param  list<CartLine>  $lines
     */
    public function evaluate(Coupon $coupon, array $lines, int $subtotal, ?string $phone = null, ?CarbonInterface $at = null): CouponResult
    {
        $at ??= now();
        if (! $coupon->is_active) {
            throw new CouponRuleViolation('This coupon code is not valid.');
        }
        if ($coupon->starts_at !== null && $coupon->starts_at->gt($at)) {
            throw new CouponRuleViolation('This coupon is not active yet.');
        }
        if ($coupon->ends_at !== null && $coupon->ends_at->lte($at)) {
            throw new CouponRuleViolation('This coupon has expired.');
        }
        if ($subtotal < $coupon->min_order_amount) {
            throw new CouponRuleViolation('Spend at least '.Money::format($coupon->min_order_amount).' (before VAT and delivery) to use this coupon.');
        }
        if ($coupon->usage_limit !== null && $this->uses($coupon) >= $coupon->usage_limit) {
            throw new CouponRuleViolation('This coupon has been fully used.');
        }
        if ($phone !== null && $coupon->per_customer_limit !== null && $this->uses($coupon, $phone) >= $coupon->per_customer_limit) {
            throw new CouponRuleViolation('You have already used this coupon the maximum number of times.');
        }

        [$eligible, $skippedForSale] = $this->eligibleLines($coupon, $lines, $at);
        if ($eligible === []) {
            throw new CouponRuleViolation($skippedForSale
                ? 'This coupon can’t be used on items that are already on sale.'
                : 'This coupon doesn’t apply to the items in your cart.');
        }

        $base = array_sum(array_map(fn (int $i) => $lines[$i]->lineTotal, $eligible));
        $discount = $coupon->type === 'percent'
            ? intdiv($base * min(100, $coupon->value), 100)
            : min($coupon->value, $base);
        if ($coupon->max_discount_amount !== null) {
            $discount = min($discount, $coupon->max_discount_amount);
        }

        return new CouponResult($coupon, $discount, $this->share($discount, $eligible, $lines), $coupon->free_shipping);
    }

    /** Orders that used the coupon and were not cancelled (optionally for one phone). */
    public function uses(Coupon $coupon, ?string $phone = null): int
    {
        return CouponRedemption::query()
            ->where('coupon_id', $coupon->id)
            ->when($phone !== null, fn ($q) => $q->where('phone', $phone))
            ->whereHas('order', fn ($q) => $q->where('status', '!=', OrderStatus::Cancelled->value))
            ->count();
    }

    /**
     * @param  list<CartLine>  $lines
     * @return array{0: list<int>, 1: bool}
     */
    private function eligibleLines(Coupon $coupon, array $lines, CarbonInterface $at): array
    {
        $targetIds = $coupon->scope === 'all' ? [] : $coupon->targets()->pluck('target_id')->map(fn ($id) => (int) $id)->all();
        $categoryIds = $coupon->scope === 'categories' ? $this->withSubcategories($targetIds) : [];
        // One query for every product's categories (no N+1).
        $productIds = array_map(fn (CartLine $l) => $l->variant->product_id, $lines);
        $inCategories = $categoryIds === [] ? [] : array_flip(
            DB::table('category_product')->whereIn('product_id', $productIds)->whereIn('category_id', $categoryIds)
                ->pluck('product_id')->map(fn ($id) => (int) $id)->all(),
        );

        $eligible = [];
        $skippedForSale = false;
        foreach ($lines as $i => $line) {
            if (! $line->available) {
                continue;
            }
            $product = $line->variant->product;
            $inScope = match ($coupon->scope) {
                'products' => in_array($product->id, $targetIds, true),
                'categories' => isset($inCategories[$product->id]) || in_array($product->primary_category_id, $categoryIds, true),
                default => true,
            };
            if (! $inScope) {
                continue;
            }
            if (! $coupon->applies_to_sale_items && $line->variant->saleActive($at)) {
                $skippedForSale = true;

                continue;
            }
            $eligible[] = $i;
        }

        return [$eligible, $skippedForSale];
    }

    /**
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function withSubcategories(array $ids): array
    {
        $all = $ids;
        $level = $ids;
        // Categories are at most 3 levels deep.
        for ($depth = 0; $depth < 3 && $level !== []; $depth++) {
            $level = Category::query()->whereIn('parent_id', $level)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $all = [...$all, ...$level];
        }

        return array_values(array_unique($all));
    }

    /**
     * @param  list<int>  $eligible
     * @param  list<CartLine>  $lines
     * @return array<int, int>
     */
    private function share(int $discount, array $eligible, array $lines): array
    {
        $base = array_sum(array_map(fn (int $i) => $lines[$i]->lineTotal, $eligible));
        $shares = [];
        $remainders = [];
        foreach ($eligible as $i) {
            $exact = $base === 0 ? 0 : $discount * $lines[$i]->lineTotal;
            $shares[$i] = $base === 0 ? 0 : intdiv($exact, $base);
            $remainders[$i] = $base === 0 ? 0 : $exact % $base;
        }
        $left = $discount - array_sum($shares);
        arsort($remainders);
        foreach (array_keys($remainders) as $i) {
            if ($left <= 0) {
                break;
            }
            $shares[$i]++;
            $left--;
        }

        return $shares;
    }
}
