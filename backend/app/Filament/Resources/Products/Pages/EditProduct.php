<?php

namespace App\Filament\Resources\Products\Pages;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Exceptions\ProductRuleViolation;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductService;
use App\Filament\Resources\Products\ProductResource;
use App\Models\User;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditProduct extends EditRecord
{
    protected static string $resource = ProductResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Product $product */
        $product = $this->getRecord();
        $data['type'] = $product->type->value;
        $data['status'] = $product->status->value;
        $data['category_ids'] = $product->categories()->pluck('categories.id')->all();
        $data['descriptive_value_ids'] = $product->attributeValues()->pluck('attribute_values.id')->all();
        $data['bundle_items'] = $product->bundleItems()->get(['component_variant_id', 'quantity'])->toArray();

        $images = $product->images()->get(['media_id', 'alt_text', 'variant_id']);
        $main = $images->shift();
        $data['main_media_id'] = $main?->media_id;
        $data['main_alt_text'] = $main?->alt_text;
        $data['gallery'] = $images->map(fn ($i) => ['media_id' => $i->media_id, 'alt_text' => $i->alt_text, 'variant_id' => $i->variant_id])->all();

        $links = $product->links()->get(['linked_product_id', 'type']);
        foreach (ProductLinkType::cases() as $type) {
            $data['links'][$type->value] = $links->where('type', $type)->pluck('linked_product_id')->values()->all();
        }
        $data['tag_names'] = $product->tags()->pluck('name')->all();

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Product $record */
        /** @var User $actor */
        $actor = auth()->user();

        try {
            return app(ProductService::class)->update($record, ProductFormData::toService($data, creating: false), $actor);
        } catch (ProductRuleViolation $e) {
            throw ProductFormData::toValidation($e, creating: false);
        }
    }
}
