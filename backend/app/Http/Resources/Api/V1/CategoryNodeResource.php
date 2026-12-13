<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One node of GET /categories: ['category' => Category, 'children' => nodes].
 */
class CategoryNodeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Category $category */
        $category = $this->resource['category'];

        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'path' => $category->path,
            'url' => $category->url(),
            'image' => ImagePayload::from($category->image_path, $category->image_alt ?? $category->name),
            'children' => self::collection($this->resource['children']),
        ];
    }
}
