<?php

namespace App\Domain\Promotions\Services;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Promotions\Exceptions\CouponRuleViolation;
use App\Domain\Promotions\Models\Coupon;
use App\Models\User;
use App\Support\Money\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Staff create and edit coupons (Marketing → Coupons). Needs prices.manage
 * (a coupon changes what customers pay). Every change is in the
 * activity log ("promotions"). A used coupon can't be deleted: turn it off.
 */
final class CouponService
{
    /**
     * Form input: code, description, type, percent | amount (taka), min_order, max_discount (taka),
     * scope, category_ids, product_ids, free_shipping, applies_to_sale_items, usage_limit,
     * per_customer_limit, starts_at, ends_at (UTC), is_active.
     *
     * @param  array<string, mixed>  $input
     */
    public function save(array $input, ?Coupon $coupon, User $actor): Coupon
    {
        $this->authorize($actor);

        $code = Coupon::normaliseCode((string) ($input['code'] ?? ''));
        if (preg_match('/^[A-Z0-9_-]{3,40}$/', $code) !== 1) {
            throw new CouponRuleViolation('Use 3–40 letters, numbers, - or _ (no spaces).', 'code');
        }
        if (Coupon::query()->where('code', $code)->when($coupon, fn ($q) => $q->whereKeyNot($coupon->id))->exists()) {
            throw new CouponRuleViolation('Another coupon already uses this code.', 'code');
        }

        $type = (string) ($input['type'] ?? '');
        if (! array_key_exists($type, Coupon::TYPES)) {
            throw new CouponRuleViolation('Choose a discount type.', 'type');
        }
        $freeShipping = (bool) ($input['free_shipping'] ?? false);
        if ($type === 'percent') {
            $value = filter_var($input['percent'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
            if ($value === false) {
                throw new CouponRuleViolation('Enter a whole percent from 0 to 100.', 'percent');
            }
        } else {
            $value = $this->money($input['amount'] ?? null, 'amount') ?? 0;
        }
        if ($value === 0 && ! $freeShipping) {
            throw new CouponRuleViolation('Give a discount, free delivery, or both.', $type === 'percent' ? 'percent' : 'amount');
        }

        $scope = (string) ($input['scope'] ?? 'all');
        if (! array_key_exists($scope, Coupon::SCOPES)) {
            throw new CouponRuleViolation('Choose what the coupon applies to.', 'scope');
        }
        $targets = match ($scope) {
            'categories' => $this->ids($input['category_ids'] ?? [], Category::class, 'category_ids'),
            'products' => $this->ids($input['product_ids'] ?? [], Product::class, 'product_ids'),
            default => [],
        };

        $startsAt = $this->date($input['starts_at'] ?? null);
        $endsAt = $this->date($input['ends_at'] ?? null);
        if ($startsAt !== null && $endsAt !== null && $endsAt->lte($startsAt)) {
            throw new CouponRuleViolation('The end must be after the start.', 'ends_at');
        }

        $attributes = [
            'code' => $code,
            'description' => ($d = trim(strip_tags((string) ($input['description'] ?? '')))) === '' ? null : mb_substr($d, 0, 200),
            'type' => $type,
            'value' => $value,
            'scope' => $scope,
            'min_order_amount' => $this->money($input['min_order'] ?? null, 'min_order') ?? 0,
            'max_discount_amount' => $type === 'percent' ? $this->money($input['max_discount'] ?? null, 'max_discount') : null,
            'free_shipping' => $freeShipping,
            'applies_to_sale_items' => (bool) ($input['applies_to_sale_items'] ?? false),
            'usage_limit' => $this->limit($input['usage_limit'] ?? null, 'usage_limit'),
            'per_customer_limit' => $this->limit($input['per_customer_limit'] ?? null, 'per_customer_limit'),
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'is_active' => (bool) ($input['is_active'] ?? true),
        ];

        return DB::transaction(function () use ($coupon, $attributes, $targets, $scope, $actor) {
            $before = $coupon?->only(array_keys($attributes));
            $coupon ??= new Coupon;
            $coupon->forceFill($attributes);
            $coupon->save();
            $coupon->targets()->delete();
            $type = $scope === 'categories' ? 'category' : 'product';
            foreach ($targets as $id) {
                $coupon->targets()->create(['target_type' => $type, 'target_id' => $id]);
            }
            activity('promotions')->performedOn($coupon)->causedBy($actor)
                ->event($before === null ? 'created' : 'updated')
                ->withProperties(['old' => $before, 'attributes' => $coupon->only(array_keys($attributes)), 'targets' => $targets])
                ->log("Coupon {$coupon->code} saved");

            return $coupon;
        });
    }

    public function delete(Coupon $coupon, User $actor): void
    {
        $this->authorize($actor);
        if ($coupon->redemptions()->exists()) {
            throw new CouponRuleViolation('This coupon has been used on orders. Turn it off instead of deleting it.', 'code');
        }
        activity('promotions')->performedOn($coupon)->causedBy($actor)->event('deleted')->log("Coupon {$coupon->code} deleted");
        $coupon->delete();
    }

    private function authorize(User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::PricesManage->value)) {
            throw new CouponRuleViolation('You don’t have permission to manage coupons.', 'permission');
        }
    }

    private function money(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Money::parse(is_int($value) ? $value : (string) $value);
        } catch (InvalidArgumentException) {
            throw new CouponRuleViolation('Enter an amount like 500 or 99.50.', $field);
        }
    }

    private function limit(mixed $value, string $field): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $n = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000000]]);
        if ($n === false) {
            throw new CouponRuleViolation('Enter a whole number of 1 or more, or leave empty for no limit.', $field);
        }

        return $n;
    }

    /**
     * @param  class-string<Category|Product>  $model
     * @return list<int>
     */
    private function ids(mixed $ids, string $model, string $field): array
    {
        $ids = array_values(array_unique(array_map('intval', (array) $ids)));
        if ($ids === [] || $model::query()->whereKey($ids)->count() !== count($ids)) {
            throw new CouponRuleViolation('Choose at least one, from the list.', $field);
        }

        return $ids;
    }

    private function date(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse((string) $value, 'UTC');
    }
}
