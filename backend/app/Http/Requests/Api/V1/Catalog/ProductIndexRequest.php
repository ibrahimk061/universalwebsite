<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Domain\Catalog\Queries\ProductListing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductIndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'category' => ['nullable', 'string', 'max:191'],
            'brand' => ['nullable', 'string', 'max:500'],
            'attr' => ['nullable', 'array', 'max:10'],
            'attr.*' => ['string', 'max:500'],
            'price_min' => ['nullable', 'integer', 'min:0'],
            'price_max' => ['nullable', 'integer', 'min:0'],
            'in_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(ProductListing::SORTS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.ProductListing::MAX_PER_PAGE],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        $csv = fn (?string $v) => $v === null ? [] : array_values(array_filter(array_map('trim', explode(',', $v))));

        return [
            'brands' => $csv($this->input('brand')),
            'attr' => array_map(fn ($v) => $csv(is_string($v) ? $v : null), (array) $this->input('attr', [])),
            'price_min' => $this->filled('price_min') ? $this->integer('price_min') : null,
            'price_max' => $this->filled('price_max') ? $this->integer('price_max') : null,
            'in_stock' => $this->boolean('in_stock'),
            'sort' => $this->input('sort'),
            'page' => $this->integer('page', 1),
            'per_page' => $this->integer('per_page', 24),
        ];
    }
}
