<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Filament\Resources\Integrations\SmsIntegrationResource;
use Filament\Resources\Pages\ListRecords;

class ListSmsIntegrations extends ListRecords
{
    protected static string $resource = SmsIntegrationResource::class;

    protected function getHeaderActions(): array
    {
        return [SmsIntegrationResource::addAction()];
    }
}
