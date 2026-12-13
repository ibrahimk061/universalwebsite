<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Filament\Resources\Integrations\Pages\ListSmsIntegrations;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class SmsIntegrationResource extends IntegrationResource
{
    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'integrations/sms';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftEllipsis;

    public static function category(): IntegrationCategory
    {
        return IntegrationCategory::Sms;
    }

    public static function getPages(): array
    {
        return ['index' => ListSmsIntegrations::route('/')];
    }
}
