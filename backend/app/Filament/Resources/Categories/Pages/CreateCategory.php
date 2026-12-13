<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Domain\Catalog\Exceptions\CategoryRuleViolation;
use App\Domain\Catalog\Services\CategoryService;
use App\Filament\Resources\Categories\CategoryResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class CreateCategory extends CreateRecord
{
    protected static string $resource = CategoryResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(CategoryService::class)->create($data);
        } catch (CategoryRuleViolation $e) {
            throw ValidationException::withMessages(['data.'.$e->field => $e->getMessage()]);
        }
    }
}
