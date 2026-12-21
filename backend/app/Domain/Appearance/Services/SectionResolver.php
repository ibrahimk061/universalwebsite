<?php

namespace App\Domain\Appearance\Services;

use App\Domain\Appearance\Support\Fields;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Catalog\Queries\ProductListing;
use App\Domain\Media\Models\Media;
use App\Domain\Reviews\Enums\ReviewStatus;
use App\Domain\Reviews\Models\ProductReview;
use App\Http\Resources\Api\V1\ImagePayload;
use App\Http\Resources\Api\V1\ProductPayload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Turns stored sections and banners into what the storefront renders:
 * only enabled, in-schedule items; media ids become image objects;
 * product and category sections get live data (published products,
 * visible categories). A section with nothing to show is left out.
 */
final class SectionResolver
{
    /** @var Collection<int, Media> */
    private Collection $media;

    public function __construct(
        private readonly ProductListing $listing,
        private readonly CategoryTree $categories,
    ) {
        $this->media = collect();
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    public function sections(array $sections): array
    {
        $live = array_values(array_filter($sections, fn (array $s) => Fields::isLive((array) ($s['data'] ?? []))));
        $this->loadMedia($live);

        $out = [];
        foreach ($live as $section) {
            $d = $section['data'];
            $settings = $this->settings($section['type'], $d);
            if ($settings === null) {
                continue;
            }
            $out[] = [
                'id' => $d['id'], 'type' => $section['type'], 'variant' => $d['variant'],
                'title' => $d['title'], 'visible_on' => $d['visible_on'],
            ] + $settings;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $banners
     * @return list<array<string, mixed>>
     */
    public function banners(array $banners): array
    {
        $live = array_values(array_filter($banners, fn (array $b) => Fields::isLive($b)));
        $this->loadMedia($live);

        return array_map(fn (array $b) => [
            'id' => $b['id'], 'kind' => $b['kind'], 'text' => $b['text'],
            'image' => $this->image($b['image_media_id'], $b['alt'] ?? $b['name']),
            'mobile_image' => $this->image($b['mobile_image_media_id'], $b['alt'] ?? $b['name']),
            'link' => $b['link'], 'button_label' => $b['button_label'],
            'pages' => $b['pages'], 'frequency' => $b['frequency'], 'ends_at' => $b['ends_at'],
        ], $live);
    }

    /**
     * @param  array<string, mixed>  $d
     * @return array<string, mixed>|null
     */
    private function settings(string $type, array $d): ?array
    {
        switch ($type) {
            case 'hero_slider':
                return [
                    'slides' => array_map(fn (array $s) => [
                        'image' => $this->image($s['image_media_id'], $s['heading'] ?? null),
                        'mobile_image' => $this->image($s['mobile_image_media_id'], $s['heading'] ?? null),
                        'heading' => $s['heading'], 'text' => $s['text'], 'cta_label' => $s['cta_label'], 'link' => $s['link'],
                    ], $d['slides']),
                    'tiles' => $this->tiles($d['tiles']),
                ];
            case 'image_banner':
                return [
                    'image' => $this->image($d['image_media_id'], $d['alt']),
                    'mobile_image' => $this->image($d['mobile_image_media_id'], $d['alt']),
                    'link' => $d['link'],
                ];
            case 'dual_promo':
                return ['tiles' => $this->tiles($d['tiles'])];
            case 'offer_banners':
                // With a heading on the banner, the image is decorative (empty alt) so screen readers don't hear it twice.
                return ['items' => array_map(fn (array $o) => [
                    'image' => $this->image($o['image_media_id'], $o['heading'] !== null ? '' : null),
                    'heading' => $o['heading'], 'text' => $o['text'], 'cta_label' => $o['cta_label'], 'link' => $o['link'],
                ], $d['items'])];
            case 'product_grid':
                $products = $this->products($d);

                return $products === [] ? null : [
                    'source' => $d['source'], 'products' => $products, 'view_all_link' => $d['view_all_link'],
                    'banner' => $this->sideBanner($d['banner'] ?? null),
                ];
            case 'promo_strip':
                return [
                    'highlight' => $d['highlight'], 'highlight_note' => $d['highlight_note'], 'heading' => $d['heading'], 'text' => $d['text'],
                    'cta_label' => $d['cta_label'], 'link' => $d['link'],
                    // Background photo is decorative: the words carry the message.
                    'image' => $this->image($d['image_media_id'], ''),
                ];
            case 'deal_countdown':
                $products = $this->deals($d);

                return $products === [] ? null : ['products' => $products, 'view_all_link' => $d['view_all_link']];
            case 'category_showcase':
                $visible = $this->categories->visible();
                $items = array_values(array_filter(array_map(function (int $id) use ($visible) {
                    $c = $visible->get($id);

                    return $c === null ? null : [
                        'id' => $c->id, 'name' => $c->name, 'url' => $c->url(),
                        'image' => ImagePayload::from($c->image_path, $c->image_alt ?? $c->name),
                    ];
                }, $d['category_ids'])));

                return $items === [] ? null : ['categories' => $items];
            case 'category_tabs':
                // Hidden categories and categories with no products are dropped; one tab left still renders.
                $tabs = [];
                foreach ($d['category_ids'] as $id) {
                    $category = $this->visibleCategory((int) $id);
                    $products = $category === null ? [] : $this->listing->query(['category' => $category])
                        ->with(ProductListing::cardRelations())->limit((int) $d['limit'])->get()
                        ->map(fn (Product $p) => ProductPayload::card($p))->all();
                    if ($products !== []) {
                        $tabs[] = ['id' => $category->id, 'name' => $category->name, 'url' => $category->url(), 'products' => $products];
                    }
                }

                return $tabs === [] ? null : ['tabs' => $tabs];
            case 'brand_showcase':
                // Only active brands that have a logo: a text-only tile would look broken in a logo strip.
                $brands = Brand::query()->where('is_active', true)->whereNotNull('logo_path')
                    ->whereIn('id', array_column($d['items'], 'brand_id'))->get()->keyBy('id');
                $items = array_values(array_filter(array_map(function (array $item) use ($brands) {
                    $b = $brands->get($item['brand_id']);

                    return $b === null ? null : [
                        'id' => $b->id, 'name' => $b->name, 'link' => $item['link'],
                        'logo' => ImagePayload::from($b->logo_path, $b->name),
                    ];
                }, $d['items'])));

                return $items === [] ? null : ['brands' => $items];
            case 'marquee':
                return ['messages' => $d['messages'], 'link' => $d['link']];
            case 'service_cards':
                return ['cards' => $d['cards']];
            case 'testimonials':
                return ['items' => $d['items']];
            case 'product_reviews':
                $items = $this->latestReviews((int) $d['limit']);

                return $items === [] ? null : ['reviews' => $items];
            case 'video':
                return ['url' => $d['url']];
            case 'rich_text':
                return ['html' => $d['html']];
            case 'faq':
                return ['items' => $d['items']];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $d
     * @return list<array<string, mixed>>
     */
    private function products(array $d): array
    {
        $limit = (int) $d['limit'];
        $query = match ($d['source']) {
            'category' => ($category = $this->visibleCategory((int) $d['category_id'])) === null
                ? null : $this->listing->query(['category' => $category]),
            'featured' => $this->listing->query([])->where('is_featured', true),
            'sale' => $this->listing->query([])->whereHas('variants', fn (Builder $v) => ProductVariant::whereSaleActive($v->where('is_active', true))),
            'manual' => $this->listing->query([])->whereIn('id', $d['product_ids']),
            default => $this->listing->query([]),
        };
        if ($query === null) {
            return [];
        }
        $products = $query->with(ProductListing::cardRelations())->limit($limit)->get();
        if ($d['source'] === 'manual') {
            $order = array_flip($d['product_ids']);
            $products = $products->sortBy(fn (Product $p) => $order[$p->id] ?? PHP_INT_MAX)->values();
        }

        return $products->map(fn (Product $p) => ProductPayload::card($p))->all();
    }

    /**
     * Published products with a running sale that has an end time, ending soonest first.
     * Never shows a countdown without a real end (CLAUDE.md: no fake urgency).
     *
     * @param  array<string, mixed>  $d
     * @return list<array<string, mixed>>
     */
    private function deals(array $d): array
    {
        $dated = fn (Builder $v) => ProductVariant::whereSaleActive($v->where('is_active', true))->whereNotNull('sale_ends_at');
        $query = $this->listing->query([])->whereHas('variants', $dated)
            ->reorder()
            ->orderBy(ProductVariant::query()->selectRaw('min(sale_ends_at)')->whereColumn('product_id', 'products.id')->where($dated))
            ->orderBy('products.id');
        if ($d['source'] === 'manual') {
            $query->whereIn('products.id', $d['product_ids']);
        }

        return $query->with(ProductListing::cardRelations())->limit((int) $d['limit'])->get()
            ->map(fn (Product $p) => ProductPayload::card($p))->all();
    }

    private function visibleCategory(int $id): ?Category
    {
        return $this->categories->visible()->has($id) ? Category::query()->find($id) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $tiles
     * @return list<array<string, mixed>>
     */
    private function tiles(array $tiles): array
    {
        return array_map(fn (array $t) => [
            'image' => $this->image($t['image_media_id'], $t['label'] ?? null), 'label' => $t['label'], 'link' => $t['link'],
        ], $tiles);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function loadMedia(array $items): void
    {
        $ids = [];
        array_walk_recursive($items, function ($value, $key) use (&$ids) {
            if (is_string($key) && str_ends_with($key, 'media_id') && is_int($value) && ! $this->media->has($value)) {
                $ids[] = $value;
            }
        });
        if ($ids !== []) {
            $this->media = $this->media->union(Media::query()->whereIn('id', array_unique($ids))->get()->keyBy('id'));
        }
    }

    /**
     * @param  array<string, mixed>|null  $b
     * @return array<string, mixed>|null
     */
    private function sideBanner(?array $b): ?array
    {
        if ($b === null) {
            return null;
        }
        // With a heading the image is decorative (empty alt) so screen readers don't hear it twice.
        $image = $this->image($b['image_media_id'], $b['heading'] !== null ? '' : null);
        if ($image === null && $b['heading'] === null) {
            return null;
        }

        return [
            'image' => $image, 'eyebrow' => $b['eyebrow'], 'heading' => $b['heading'], 'text' => $b['text'],
            'cta_label' => $b['cta_label'], 'link' => $b['link'], 'tone' => $b['tone'],
        ];
    }

    /**
     * @return array{url: string, alt: string, width: int|null, height: int|null}|null
     */
    private function image(?int $id, ?string $alt): ?array
    {
        $m = $id === null ? null : $this->media->get($id);

        return $m === null ? null : [
            'url' => $m->url(),
            'alt' => $alt ?? $m->alt_text ?? '',
            'width' => $m->width,
            'height' => $m->height,
        ];
    }

    /**
     * Newest approved reviews of products that are still published (only genuine,
     * staff-approved reviews; owner decision 2026-12-21).
     *
     * @return list<array<string, mixed>>
     */
    private function latestReviews(int $limit): array
    {
        return ProductReview::query()
            ->where('status', ReviewStatus::Approved->value)
            ->whereHas('product', fn (Builder $q) => $q->published())
            ->with(['author:id,name', 'product' => fn ($q) => $q->with(ProductListing::cardRelations())])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->limit($limit)->get()
            ->map(fn (ProductReview $r) => [
                'id' => $r->id,
                'author' => $r->authorDisplayName(),
                'verified_buyer' => true,
                'rating' => $r->rating,
                'title' => $r->title,
                'body' => $r->body,
                'created_at' => $r->created_at->toIso8601ZuluString(),
                'product' => ['name' => $r->product->name, 'url' => $r->product->url(), 'image' => ProductPayload::card($r->product)['image']],
            ])->values()->all();
    }
}
