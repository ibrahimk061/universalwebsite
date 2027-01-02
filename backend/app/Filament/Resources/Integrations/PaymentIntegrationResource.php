<?php

namespace App\Filament\Resources\Integrations;

use App\Domain\Integrations\Enums\IntegrationCategory;
use App\Filament\Resources\Integrations\Pages\ListPaymentIntegrations;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

class PaymentIntegrationResource extends IntegrationResource
{
    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'integrations/payments';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    public static function category(): IntegrationCategory
    {
        return IntegrationCategory::Payment;
    }

    public static function getPages(): array
    {
        return ['index' => ListPaymentIntegrations::route('/')];
    }
}
