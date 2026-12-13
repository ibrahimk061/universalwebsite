<?php

namespace App\Filament\Resources\Integrations\Pages;

use App\Filament\Resources\Integrations\EmailIntegrationResource;
use Filament\Resources\Pages\ListRecords;

class ListEmailIntegrations extends ListRecords
{
    protected static string $resource = EmailIntegrationResource::class;

    protected function getHeaderActions(): array
    {
        return [EmailIntegrationResource::addAction()];
    }
}
