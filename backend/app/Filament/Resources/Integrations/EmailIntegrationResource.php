<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Filament\Resources\Integrations\Pages\ListEmailIntegrations;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class EmailIntegrationResource extends IntegrationResource
{
    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'integrations/email';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    public static function category(): IntegrationCategory
    {
        return IntegrationCategory::Email;
    }

    public static function getPages(): array
    {
        return ['index' => ListEmailIntegrations::route('/')];
    }
}
