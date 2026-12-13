<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Filament\Resources\Integrations\CourierIntegrationResource;
use Filament\Resources\Pages\ListRecords;

class ListCourierIntegrations extends ListRecords
{
    protected static string $resource = CourierIntegrationResource::class;

    protected function getHeaderActions(): array
    {
        return [CourierIntegrationResource::addAction()];
    }
}
