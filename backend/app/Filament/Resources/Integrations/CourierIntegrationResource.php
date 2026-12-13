<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Filament\Resources\Integrations\Pages\ListCourierIntegrations;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class CourierIntegrationResource extends IntegrationResource
{
    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'integrations/couriers';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    public static function category(): IntegrationCategory
    {
        return IntegrationCategory::Courier;
    }

    public static function getPages(): array
    {
        return ['index' => ListCourierIntegrations::route('/')];
    }
}
