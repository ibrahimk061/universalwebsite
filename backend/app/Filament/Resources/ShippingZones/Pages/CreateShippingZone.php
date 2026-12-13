<?php

namespace App\Filament\Resources\ShippingZones\Pages;

use App\Domain\Shipping\Exceptions\ShippingRuleViolation;
use App\Domain\Shipping\Services\ShippingService;
use App\Filament\Resources\ShippingZones\ShippingZoneResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateShippingZone extends CreateRecord
{
    protected static string $resource = ShippingZoneResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(ShippingService::class)->saveZone(null, ShippingZoneResource::toService($data), $actor);
        } catch (ShippingRuleViolation $e) {
            throw ShippingZoneResource::toValidation($e);
        }
    }

    protected function getRedirectUrl(): string
    {
        return ShippingZoneResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
