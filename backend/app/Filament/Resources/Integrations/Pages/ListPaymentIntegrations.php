<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Filament\Resources\Integrations\PaymentIntegrationResource;
use Filament\Resources\Pages\ListRecords;

class ListPaymentIntegrations extends ListRecords
{
    protected static string $resource = PaymentIntegrationResource::class;

    protected function getHeaderActions(): array
    {
        return [PaymentIntegrationResource::addAction()];
    }
}
