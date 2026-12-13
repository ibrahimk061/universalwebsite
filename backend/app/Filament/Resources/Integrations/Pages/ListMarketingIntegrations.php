<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Filament\Resources\Integrations\MarketingIntegrationResource;
use Filament\Resources\Pages\ListRecords;

class ListMarketingIntegrations extends ListRecords
{
    protected static string $resource = MarketingIntegrationResource::class;

    protected function getHeaderActions(): array
    {
        return [MarketingIntegrationResource::addAction()];
    }
}
