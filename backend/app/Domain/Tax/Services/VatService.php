<?php

namespace App\Domain\Tax\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Tax\Exceptions\VatRuleViolation;
use App\Domain\Tax\Models\VatRate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * VAT rates (D-12): VAT-exclusive prices, VAT added on top. Owner only
 * (settings.manage). One active default rate applies to products without
 * their own rate. Amounts are paisa, rates basis points.
 */
final class VatService
{
    /**
     * Parses a percentage typed by staff ("15", "7.5", "7.50") into basis points.
     */
    public static function parsePercent(mixed $value): int
    {
        $text = trim((string) $value);
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $text) !== 1) {
            throw new VatRuleViolation('Enter a rate like 15 or 7.5.', 'rate');
        }
        [$whole, $fraction] = array_pad(explode('.', $text), 2, '');
        $bp = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        if ($bp > 10000) {
            throw new VatRuleViolation('The rate cannot be above 100%.', 'rate');
        }

        return $bp;
    }

    /**
     * VAT on a VAT-exclusive amount, rounded half up to the nearest paisa.
     */
    public static function vatOn(int $amount, int $rateBp): int
    {
        return intdiv($amount * $rateBp + 5000, 10000);
    }

    /**
     * The rate that applies to a product: its own active rate, else the
     * active default, else 0.
     */
    public function rateFor(Product $product): ?VatRate
    {
        $own = $product->vat_rate_id === null ? null
            : VatRate::query()->whereKey($product->vat_rate_id)->where('is_active', true)->first();

        return $own ?? VatRate::query()->where('is_default', true)->where('is_active', true)->first();
    }

    /**
     * @param  array{name?: mixed, rate?: mixed, is_default?: mixed, is_active?: mixed, sort_order?: mixed}  $data
     */
    public function save(?VatRate $rate, array $data, User $actor): VatRate
    {
        $this->authorize($actor);
        $rate ??= new VatRate;

        $name = trim((string) ($data['name'] ?? $rate->name ?? ''));
        if ($name === '' || mb_strlen($name) > 80) {
            throw new VatRuleViolation('Enter a name (max 80 characters).', 'name');
        }
        $bp = array_key_exists('rate', $data) ? self::parsePercent($data['rate']) : $rate->rate_bp;
        if (! is_int($bp)) {
            throw new VatRuleViolation('Enter a rate.', 'rate');
        }
        $active = (bool) ($data['is_active'] ?? $rate->is_active);
        $default = (bool) ($data['is_default'] ?? $rate->is_default);
        if ($default && ! $active) {
            throw new VatRuleViolation('The default rate must be active.', 'is_active');
        }
        if ($rate->is_default && ! $default) {
            throw new VatRuleViolation('Make another rate the default instead.', 'is_default');
        }

        return DB::transaction(function () use ($rate, $data, $name, $bp, $active, $default) {
            if ($default) {
                VatRate::query()->where('is_default', true)
                    ->when($rate->exists, fn ($query) => $query->whereKeyNot($rate->id))
                    ->get()->each(fn (VatRate $other) => $other->forceFill(['is_default' => false])->save());
            }
            $rate->fill(['name' => $name, 'rate_bp' => $bp, 'is_active' => $active, 'sort_order' => (int) ($data['sort_order'] ?? $rate->sort_order)]);
            $rate->is_default = $default;
            $rate->save();

            return $rate;
        });
    }

    public function delete(VatRate $rate, User $actor): void
    {
        $this->authorize($actor);
        if ($rate->is_default) {
            throw new VatRuleViolation('Make another rate the default before deleting this one.', 'is_default');
        }
        if (Product::query()->where('vat_rate_id', $rate->id)->exists()) {
            throw new VatRuleViolation('Products still use this rate. Change them first.', 'products');
        }
        $rate->delete();
    }

    private function authorize(User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::SettingsManage->value)) {
            throw new VatRuleViolation('Only the Owner can change VAT rates.', 'permission');
        }
    }
}
