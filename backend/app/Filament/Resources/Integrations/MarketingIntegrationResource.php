<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Filament\Resources\Integrations\Pages\ListMarketingIntegrations;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class MarketingIntegrationResource extends IntegrationResource
{
    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'integrations/marketing';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMegaphone;

    public static function category(): IntegrationCategory
    {
        return IntegrationCategory::Marketing;
    }

    public static function getPages(): array
    {
        return ['index' => ListMarketingIntegrations::route('/')];
    }
}
