<?php

namespace App\Domain\Promotions\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Changes are logged by CouponService (activity log "promotions").
 *
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property string $type percent|fixed
 * @property int $value whole percent, or paisa for fixed
 * @property string $scope all|categories|products
 * @property int $min_order_amount
 * @property int|null $max_discount_amount
 * @property bool $free_shipping
 * @property bool $applies_to_sale_items
 * @property int|null $usage_limit
 * @property int|null $per_customer_limit
 * @property Carbon|null $starts_at
 * @property Carbon|null $ends_at
 * @property bool $is_active
 */
class Coupon extends Model
{
    public const TYPES = ['percent' => 'Percentage off', 'fixed' => 'Fixed amount off'];

    public const SCOPES = ['all' => 'Whole order', 'categories' => 'Selected categories', 'products' => 'Selected products'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'value' => 'integer',
            'min_order_amount' => 'integer',
            'max_discount_amount' => 'integer',
            'free_shipping' => 'boolean',
            'applies_to_sale_items' => 'boolean',
            'usage_limit' => 'integer',
            'per_customer_limit' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /** @return HasMany<CouponTarget, $this> */
    public function targets(): HasMany
    {
        return $this->hasMany(CouponTarget::class);
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    public static function normaliseCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code) ?? '');
    }

    public function isRunning(?CarbonInterface $at = null): bool
    {
        $at ??= now();

        return $this->is_active
            && ($this->starts_at === null || $this->starts_at->lte($at))
            && ($this->ends_at === null || $this->ends_at->gt($at));
    }
}
