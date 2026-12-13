<?php

namespace App\Domain\Shipping\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Shipping\Enums\ShippingCalculation;
use App\Domain\Shipping\Enums\ShippingMethodType;
use App\Domain\Shipping\Exceptions\ShippingRuleViolation;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Shipping\Models\ShippingMethod;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Models\ShippingZoneRegion;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Admin rules for delivery zones, delivery options and shipping classes
 * (owner decision D-5, FlowTech model). Every write needs shipping.manage.
 * Amounts are paisa.
 */
final class ShippingService
{
    /** Sanity cap on any single delivery amount: ৳100,000. */
    public const MAX_AMOUNT = 10_000_000;

    /**
     * @param  array{name?: mixed, is_catch_all?: mixed, is_active?: mixed, sort_order?: mixed, regions?: mixed}  $data
     *                                                                                                                   regions: list of {district, police_station?}
     */
    public function saveZone(?ShippingZone $zone, array $data, User $actor): ShippingZone
    {
        $this->authorize($actor);
        $zone ??= new ShippingZone;

        $name = trim((string) ($data['name'] ?? $zone->name ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ShippingRuleViolation('Enter a zone name (max 120 characters).', 'name');
        }
        $catchAll = (bool) ($data['is_catch_all'] ?? $zone->is_catch_all);
        $regions = $this->regions($data['regions'] ?? null, $zone, $catchAll);

        if ($catchAll && ShippingZone::query()->where('is_catch_all', true)
            ->when($zone->exists, fn ($query) => $query->whereKeyNot($zone->id))->exists()) {
            throw new ShippingRuleViolation('There is already a zone for "everywhere else".', 'is_catch_all');
        }

        return DB::transaction(function () use ($zone, $data, $name, $catchAll, $regions) {
            $zone->fill([
                'name' => $name,
                'is_catch_all' => $catchAll,
                'is_active' => (bool) ($data['is_active'] ?? $zone->is_active),
                'sort_order' => (int) ($data['sort_order'] ?? $zone->sort_order),
            ])->save();

            if ($regions !== null) {
                $zone->regions()->delete();
                $zone->regions()->createMany($regions);
            }

            return $zone->refresh();
        });
    }

    public function deleteZone(ShippingZone $zone, User $actor): void
    {
        $this->authorize($actor);
        $zone->delete();
    }

    /**
     * @param  array<string, mixed>  $data  type, title, calculation, cost, no_class_cost, min_order_amount,
     *                                      is_active, sort_order, class_costs: list of {shipping_class_id, cost}
     */
    public function saveMethod(ShippingZone $zone, ?ShippingMethod $method, array $data, User $actor): ShippingMethod
    {
        $this->authorize($actor);
        $method ??= new ShippingMethod;
        if ($method->exists && $method->shipping_zone_id !== $zone->id) {
            throw new ShippingRuleViolation('This delivery option belongs to another zone.', 'zone');
        }

        $type = ShippingMethodType::tryFrom((string) ($data['type'] ?? $method->type?->value ?? ''))
            ?? throw new ShippingRuleViolation('Choose an option type.', 'type');
        $title = trim((string) ($data['title'] ?? $method->title ?? ''));
        if ($title === '' || mb_strlen($title) > 120) {
            throw new ShippingRuleViolation('Enter a title customers will see (max 120 characters).', 'title');
        }

        $calculation = ShippingCalculation::PerOrder;
        $cost = 0;
        $noClassCost = 0;
        $minOrder = null;
        $classCosts = [];

        if ($type === ShippingMethodType::FlatRate) {
            $calculation = ShippingCalculation::tryFrom((string) ($data['calculation'] ?? ShippingCalculation::PerOrder->value))
                ?? throw new ShippingRuleViolation('Choose how the charge is calculated.', 'calculation');
            $cost = $this->amount($data['cost'] ?? 0, 'cost');
            if ($calculation === ShippingCalculation::PerClass) {
                $noClassCost = $this->amount($data['no_class_cost'] ?? 0, 'no_class_cost');
                $classCosts = $this->classCosts($data['class_costs'] ?? []);
            }
        } elseif ($type === ShippingMethodType::FreeShipping) {
            $raw = $data['min_order_amount'] ?? null;
            $minOrder = $raw === null || $raw === '' ? null : $this->amount($raw, 'min_order_amount');
        }

        return DB::transaction(function () use ($zone, $method, $data, $type, $title, $calculation, $cost, $noClassCost, $minOrder, $classCosts) {
            $method->shipping_zone_id = $zone->id;
            $method->fill([
                'type' => $type,
                'title' => $title,
                'calculation' => $calculation,
                'cost' => $cost,
                'no_class_cost' => $noClassCost,
                'min_order_amount' => $minOrder,
                'is_active' => (bool) ($data['is_active'] ?? $method->is_active),
                'sort_order' => (int) ($data['sort_order'] ?? $method->sort_order),
            ])->save();

            $method->classCosts()->delete();
            $method->classCosts()->createMany($classCosts);

            return $method->refresh();
        });
    }

    public function deleteMethod(ShippingMethod $method, User $actor): void
    {
        $this->authorize($actor);
        $method->delete();
    }

    /**
     * @param  array{name?: mixed, slug?: mixed, description?: mixed}  $data
     */
    public function saveClass(?ShippingClass $class, array $data, User $actor): ShippingClass
    {
        $this->authorize($actor);
        $class ??= new ShippingClass;

        $name = trim((string) ($data['name'] ?? $class->name ?? ''));
        if ($name === '' || mb_strlen($name) > 120) {
            throw new ShippingRuleViolation('Enter a class name (max 120 characters).', 'name');
        }
        $slug = Str::slug((string) (($data['slug'] ?? '') !== '' ? $data['slug'] : $name));
        if ($slug === '' || ShippingClass::query()->where('slug', $slug)
            ->when($class->exists, fn ($query) => $query->whereKeyNot($class->id))->exists()) {
            throw new ShippingRuleViolation('This slug is empty or already used.', 'slug');
        }

        $description = trim((string) ($data['description'] ?? ''));
        $class->fill(['name' => $name, 'slug' => $slug, 'description' => $description === '' ? null : mb_substr($description, 0, 255)])->save();

        return $class;
    }

    public function deleteClass(ShippingClass $class, User $actor): void
    {
        $this->authorize($actor);
        // products.shipping_class_id and class costs are cleared by their foreign keys.
        $class->delete();
    }

    /**
     * @return list<array{district: string, police_station: string}>|null null = leave regions unchanged
     */
    private function regions(mixed $input, ShippingZone $zone, bool $catchAll): ?array
    {
        if ($input === null) {
            if (! $zone->exists && ! $catchAll) {
                throw new ShippingRuleViolation('Add at least one district.', 'regions');
            }

            return $catchAll ? [] : null;
        }
        if (! is_array($input)) {
            throw new ShippingRuleViolation('Regions must be a list.', 'regions');
        }
        if ($catchAll) {
            if ($input !== []) {
                throw new ShippingRuleViolation('The "everywhere else" zone covers all areas not in other zones; remove its districts.', 'regions');
            }

            return [];
        }
        if ($input === []) {
            throw new ShippingRuleViolation('Add at least one district.', 'regions');
        }

        $regions = [];
        foreach (array_values($input) as $row) {
            $row = (array) $row;
            $district = BangladeshGeo::district(is_string($row['district'] ?? null) ? $row['district'] : null)
                ?? throw new ShippingRuleViolation('Unknown district: '.((string) ($row['district'] ?? '')), 'regions');
            $stationInput = trim((string) ($row['police_station'] ?? ''));
            $station = '';
            if ($stationInput !== '') {
                $station = BangladeshGeo::policeStation($district, $stationInput)
                    ?? throw new ShippingRuleViolation("Unknown police station {$stationInput} in {$district}.", 'regions');
            }
            $key = $district.'|'.$station;
            if (isset($regions[$key])) {
                throw new ShippingRuleViolation(trim("{$district} {$station}").' is listed twice.', 'regions');
            }
            $regions[$key] = ['district' => $district, 'police_station' => $station];
        }

        foreach ($regions as $region) {
            $taken = ShippingZoneRegion::query()->with('zone:id,name')
                ->where('district', $region['district'])->where('police_station', $region['police_station'])
                ->when($zone->exists, fn ($query) => $query->where('shipping_zone_id', '!=', $zone->id))
                ->first();
            if ($taken !== null) {
                $label = $region['police_station'] === '' ? $region['district'] : $region['district'].' / '.$region['police_station'];
                throw new ShippingRuleViolation("{$label} is already in the zone \"{$taken->zone->name}\".", 'regions');
            }
        }

        return array_values($regions);
    }

    /**
     * @return list<array{shipping_class_id: int, cost: int}>
     */
    private function classCosts(mixed $input): array
    {
        $rows = [];
        foreach ((array) $input as $row) {
            $row = (array) $row;
            $classId = (int) ($row['shipping_class_id'] ?? 0);
            if (! ShippingClass::query()->whereKey($classId)->exists()) {
                throw new ShippingRuleViolation('Choose an existing shipping class.', 'class_costs');
            }
            if (isset($rows[$classId])) {
                throw new ShippingRuleViolation('Each shipping class can have one cost only.', 'class_costs');
            }
            $rows[$classId] = ['shipping_class_id' => $classId, 'cost' => $this->amount($row['cost'] ?? null, 'class_costs')];
        }

        return array_values($rows);
    }

    private function amount(mixed $value, string $field): int
    {
        if (is_string($value) && ctype_digit($value)) {
            $value = (int) $value;
        }
        if (! is_int($value) || $value < 0 || $value > self::MAX_AMOUNT) {
            throw new ShippingRuleViolation('Enter an amount between 0 and '.self::MAX_AMOUNT.' paisa.', $field);
        }

        return $value;
    }

    private function authorize(User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::ShippingManage->value)) {
            throw new ShippingRuleViolation('You do not have permission to change delivery settings.', 'permission');
        }
    }
}
