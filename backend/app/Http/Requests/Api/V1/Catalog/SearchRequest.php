<?php

namespace App\Http\Requests\Api\V1\Catalog;

use App\Domain\Catalog\Queries\ProductListing;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SearchRequest extends FormRequest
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
            'q' => ['required', 'string', 'min:2', 'max:100'],
            'in_stock' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(ProductListing::SEARCH_SORTS)],
            'page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.ProductListing::MAX_PER_PAGE],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function filters(): array
    {
        return [
            'q' => $this->term(),
            'in_stock' => $this->boolean('in_stock'),
            'sort' => $this->input('sort') ?? 'relevance',
            'page' => $this->integer('page', 1),
            'per_page' => $this->integer('per_page', 24),
        ];
    }

    public function term(): string
    {
        return trim((string) $this->input('q'));
    }
}
