<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Filament\Resources\Integrations\Pages\ListMessagingIntegrations;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class MessagingIntegrationResource extends IntegrationResource
{
    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'integrations/messaging';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    public static function category(): IntegrationCategory
    {
        return IntegrationCategory::Messaging;
    }

    public static function getPages(): array
    {
        return ['index' => ListMessagingIntegrations::route('/')];
    }
}
