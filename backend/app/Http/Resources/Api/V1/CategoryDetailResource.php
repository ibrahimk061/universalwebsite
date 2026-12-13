<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Content\Models\Faq;
use App\Support\Html\RichText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /categories/{path}. Products, filters and the price table rows arrive
 * with the product module (P1-3b); until then they are empty.
 *
 * @property Category $resource
 */
class CategoryDetailResource extends JsonResource
{
    /** @param list<Category> $breadcrumb */
    public function __construct(Category $category, private readonly array $breadcrumb)
    {
        parent::__construct($category);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $category = $this->resource;
        $seo = $category->seo;
        $canonical = config('store.storefront_url').$category->url();

        return [
            'id' => $category->id,
            'name' => $category->name,
            'slug' => $category->slug,
            'path' => $category->path,
            'url' => $category->url(),
            'depth' => $category->depth,
            'image' => ImagePayload::from($category->image_path, $category->image_alt ?? $category->name),
            'breadcrumb' => array_map(fn (Category $c) => ['name' => $c->name, 'url' => $c->url()], $this->breadcrumb),
            'seo' => [
                'title' => $seo?->meta_title ?: $category->name,
                'description' => $seo?->meta_description ?: null,
                'canonical' => $canonical,
                'robots' => $seo?->robots ?: 'index,follow',
                'og_title' => $seo?->og_title ?: null,
                'og_description' => $seo?->og_description ?: null,
            ],
            'content' => [
                'intro_html' => RichText::clean($category->intro_html),
                'bottom_html' => RichText::clean($category->bottom_content_html),
                'price_table' => $category->show_price_table ? [] : null,
                'faqs' => $category->faqs
                    ->where('is_active', true)
                    ->map(fn (Faq $faq) => ['question' => $faq->question, 'answer_html' => RichText::clean($faq->answer_html) ?? ''])
                    ->values()
                    ->all(),
            ],
            'filters' => [],
            'products' => [],
        ];
    }
}
