<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Services\ProductService;
use App\Filament\Resources\Products\ProductResource;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(ProductService::class)->create(ProductFormData::toService($data, creating: true), $actor);
        } catch (ProductRuleViolation $e) {
            throw ProductFormData::toValidation($e, creating: true);
        }
    }
}
