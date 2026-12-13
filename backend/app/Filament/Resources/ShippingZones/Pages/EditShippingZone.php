<?php

namespace App\Filament\Resources\ShippingZones\Pages;

use App\Domain\Shipping\Exceptions\ShippingRuleViolation;
use App\Domain\Shipping\Models\ShippingZone;
use App\Domain\Shipping\Services\ShippingService;
use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditShippingZone extends EditRecord
{
    protected static string $resource = ShippingZoneResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var ShippingZone $zone */
        $zone = $this->getRecord();
        $data['regions'] = ShippingZoneResource::regionsForForm($zone);

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var ShippingZone $record */
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(ShippingService::class)->saveZone($record, ShippingZoneResource::toService($data), $actor);
        } catch (ShippingRuleViolation $e) {
            throw ShippingZoneResource::toValidation($e);
        }
    }
}
