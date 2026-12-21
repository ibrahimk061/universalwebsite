<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Content\Models\Faq;
use App\Support\Html\RichText;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /categories/{path}: category, breadcrumb, SEO, content blocks, filter
 * options, the first page of products and (if enabled) the live price table.
 *
 * @property Category $resource
 */
class CategoryDetailResource extends JsonResource
{
    /**
     * @param  list<Category>  $breadcrumb
     * @param  array<string, mixed>  $listing  products page, filters and price table rows
     */
    public function __construct(Category $category, private readonly array $breadcrumb, private readonly array $listing = [])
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
            // Visible sub-categories, in admin order (shown as shortcuts above the products).
            'children' => app(CategoryTree::class)->visible()
                ->filter(fn (Category $c) => $c->parent_id === $category->id)
                ->map(fn (Category $c) => ['name' => $c->name, 'url' => $c->url(), 'image' => ImagePayload::from($c->image_path, $c->image_alt ?? $c->name)])
                ->values()->all(),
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
                'price_table' => $category->show_price_table ? ($this->listing['price_table'] ?? []) : null,
                'faqs' => $category->faqs
                    ->where('is_active', true)
                    ->map(fn (Faq $faq) => ['question' => $faq->question, 'answer_html' => RichText::clean($faq->answer_html) ?? ''])
                    ->values()
                    ->all(),
            ],
            'filters' => $this->listing['filters'] ?? [],
            'products' => $this->listing['products'] ?? [],
            'products_meta' => $this->listing['products_meta'] ?? null,
        ];
    }
}
