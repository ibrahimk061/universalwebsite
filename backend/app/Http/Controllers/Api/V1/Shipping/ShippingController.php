<?php

namespace App\Http\Controllers\Api\V1\Shipping;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Models\ShippingZoneRegion;
use App\Domain\Shipping\Services\BangladeshGeo;
use App\Domain\Shipping\Services\ShippingCalculator;
use App\Domain\Shipping\Services\ShippingOption;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Shipping\ShippingEstimateRequest;
use App\Support\Money\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Delivery areas and charge estimates (docs/API_CONTRACT.md §3). Prices and
 * charges come from the database only; the request carries ids and
 * quantities.
 */
class ShippingController extends Controller
{
    public function __construct(private readonly ShippingCalculator $calculator) {}

    public function areas(): JsonResponse
    {
        $everywhere = ShippingZone::query()->where('is_catch_all', true)->where('is_active', true)
            ->whereHas('methods', fn ($query) => $query->where('is_active', true))->exists();
        $servedDistricts = $everywhere ? [] : array_flip(ShippingZoneRegion::query()
            ->whereHas('zone', fn ($query) => $query->where('is_active', true)
                ->whereHas('methods', fn ($query) => $query->where('is_active', true)))
            ->distinct()->pluck('district')->all());

        $data = [];
        foreach (BangladeshGeo::all() as $district => $stations) {
            $data[] = [
                'district' => $district,
                'police_stations' => $stations,
                'served' => $everywhere || isset($servedDistricts[$district]),
            ];
        }

        return response()->json(['data' => $data])
            ->setPublic()->setMaxAge(300);
    }

    public function estimate(ShippingEstimateRequest $request): JsonResponse
    {
        $district = BangladeshGeo::district($request->string('district')->toString())
            ?? throw ValidationException::withMessages(['district' => 'Choose a district from the list.']);
        $station = null;
        if ($request->filled('police_station')) {
            $station = BangladeshGeo::policeStation($district, $request->string('police_station')->toString())
                ?? throw ValidationException::withMessages(['police_station' => 'Choose a police station from the list.']);
        }

        /** @var array<int, int> $quantities variant id => quantity */
        $quantities = [];
        foreach ((array) $request->validated('items') as $line) {
            $id = (int) $line['variant_id'];
            $quantities[$id] = ($quantities[$id] ?? 0) + (int) $line['quantity'];
        }

        $variants = ProductVariant::query()->whereKey(array_keys($quantities))->where('is_active', true)
            ->whereHas('product', fn ($query) => $query->published())
            ->with('product:id,shipping_class_id')
            ->get()->keyBy('id');
        if ($variants->count() !== count($quantities)) {
            throw ValidationException::withMessages(['items' => 'Some items are no longer available.']);
        }

        $subtotal = 0;
        $classByProduct = [];
        foreach ($quantities as $id => $quantity) {
            /** @var ProductVariant $variant */
            $variant = $variants->get($id);
            $subtotal += $variant->currentPrice() * $quantity;
            $classByProduct[$variant->product_id] = $variant->product->shipping_class_id;
        }

        $quote = $this->calculator->quote($district, $station, array_values($classByProduct), $subtotal);

        return response()->json(['data' => [
            'district' => $district,
            'police_station' => $station,
            'served' => $quote->options !== [],
            'zone' => $quote->zone?->name,
            'subtotal' => Money::toArray($subtotal),
            'options' => array_map(fn (ShippingOption $option) => [
                'id' => $option->methodId,
                'type' => $option->type->value,
                'title' => $option->title,
                'cost' => Money::toArray($option->cost),
            ], $quote->options),
        ]]);
    }
}
