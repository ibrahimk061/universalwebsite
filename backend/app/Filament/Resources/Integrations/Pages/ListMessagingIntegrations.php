<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Filament\Resources\Integrations\MessagingIntegrationResource;
use Filament\Resources\Pages\ListRecords;

class ListMessagingIntegrations extends ListRecords
{
    protected static string $resource = MessagingIntegrationResource::class;

    protected function getHeaderActions(): array
    {
        return [MessagingIntegrationResource::addAction()];
    }
}
