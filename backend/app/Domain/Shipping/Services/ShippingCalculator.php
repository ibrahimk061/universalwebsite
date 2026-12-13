<?php

namespace App\Domain\Shipping\Services;

use App\Domain\Shipping\Enums\ShippingCalculation;
use App\Domain\Shipping\Enums\ShippingMethodType;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\Models\ShippingMethodClassCost;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Models\ShippingZoneRegion;

/**
 * Works out the delivery options and charges for an address and a cart, on
 * the server only (checkout re-runs this; client-sent charges are ignored).
 *
 * Zone match, most specific first: police station, then whole district,
 * then the active "everywhere else" zone.
 *
 * Per-class flat rate (same as the owner's FlowTech store): base cost plus
 * one charge for each shipping class in the cart; products without a class,
 * or with a class the option has no cost for, share one "no class" charge.
 */
final class ShippingCalculator
{
    public function zoneFor(string $district, ?string $policeStation): ?ShippingZone
    {
        $station = trim((string) $policeStation);
        $candidates = $station === '' ? [''] : [$station, ''];

        foreach ($candidates as $candidate) {
            $region = ShippingZoneRegion::query()
                ->where('district', $district)->where('police_station', $candidate)
                ->whereHas('zone', fn ($query) => $query->where('is_active', true))
                ->with('zone')
                ->first();
            if ($region !== null) {
                return $region->zone;
            }
        }

        return ShippingZone::query()->where('is_catch_all', true)->where('is_active', true)
            ->orderBy('sort_order')->first();
    }

    /**
     * @param  list<int|null>  $shippingClassIds  one entry per distinct product in the cart
     * @param  int  $subtotal  paisa, computed on the server from current prices
     */
    public function quote(string $district, ?string $policeStation, array $shippingClassIds, int $subtotal): ShippingQuote
    {
        $zone = $this->zoneFor($district, $policeStation);
        if ($zone === null) {
            return new ShippingQuote(null, []);
        }

        $methods = $zone->methods()->where('is_active', true)->with('classCosts')->get();
        $options = [];
        foreach ($methods as $method) {
            /** @var ShippingMethod $method */
            if ($method->type === ShippingMethodType::FreeShipping
                && $method->min_order_amount !== null && $subtotal < $method->min_order_amount) {
                continue;
            }
            $options[] = new ShippingOption($method->id, $method->type, $method->title, $this->cost($method, $shippingClassIds));
        }

        return new ShippingQuote($zone, $options);
    }

    /**
     * @param  list<int|null>  $shippingClassIds
     */
    private function cost(ShippingMethod $method, array $shippingClassIds): int
    {
        if ($method->type !== ShippingMethodType::FlatRate) {
            return 0;
        }
        if ($method->calculation === ShippingCalculation::PerOrder) {
            return $method->cost;
        }

        /** @var array<int, int> $classCosts */
        $classCosts = $method->classCosts
            ->mapWithKeys(fn (ShippingMethodClassCost $row) => [$row->shipping_class_id => $row->cost])->all();

        $charged = [];
        foreach ($shippingClassIds as $classId) {
            $key = $classId !== null && array_key_exists($classId, $classCosts) ? (string) $classId : 'none';
            $charged[$key] = $key === 'none' ? $method->no_class_cost : $classCosts[(int) $key];
        }

        return $method->cost + array_sum($charged);
    }
}
