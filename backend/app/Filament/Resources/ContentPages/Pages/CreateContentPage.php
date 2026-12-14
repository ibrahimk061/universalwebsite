<?php

namespace App\Filament\Resources\ContentPages\Pages;

use App\Domain\Content\Exceptions\PageRuleViolation;
use App\Domain\Content\Services\PageService;
use App\Filament\Resources\ContentPages\ContentPageResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateContentPage extends CreateRecord
{
    protected static string $resource = ContentPageResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(PageService::class)->create($data);
        } catch (PageRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
    }
}
