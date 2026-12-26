<?php

namespace App\Http\Resources\Api\V1;

use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Catalog\Models\AttributeValue;
use App\Domain\Catalog\Models\BundleItem;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Content\Models\Faq;
use App\Domain\Settings\Services\BusinessSettings;
use App\Domain\Tax\Services\VatService;
use App\Support\Html\RichText;
use App\Support\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /products/{slug}. Never exposes cost price or inactive variants.
 *
 * @property Product $resource
 */
class ProductDetailResource extends JsonResource
{
    /**
     * @param  list<Category>  $breadcrumb
     * @param  list<Product>  $related
     * @param  array<string, list<Product>>  $linked  upsells / frequently_bought_together
     */
    public function __construct(Product $product, private readonly array $breadcrumb, private readonly array $related = [], private readonly array $linked = [])
    {
        parent::__construct($product);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $p = $this->resource;
        $seo = $p->seo;
        $maxQty = app(BusinessSettings::class)->maxQtyPerLine();
        $vat = app(VatService::class)->rateFor($p);

        return [
            ...ProductPayload::card($p),
            'short_description' => $p->short_description,
            'description_html' => RichText::clean($p->description_html),
            'key_features' => array_values(array_filter((array) $p->key_features, 'is_string')),
            'care_instructions' => $p->care_instructions,
            'age_guidance' => $p->age_guidance,
            'breadcrumb' => [
                ...array_map(fn (Category $c) => ['name' => $c->name, 'url' => $c->url()], $this->breadcrumb),
                ['name' => $p->name, 'url' => $p->url()],
            ],
            'images' => $p->images->map(fn (ProductImage $i) => ProductPayload::image($i, $p->name))->filter()->values()->all(),
            'attributes' => $this->variationAttributes(),
            'specifications' => $this->specifications(),
            'specification_groups' => array_values(array_filter((array) $p->specification_groups, 'is_array')),
            'variants' => $p->variants->map(fn (ProductVariant $v) => [
                'id' => $v->id,
                'sku' => $v->sku,
                'options' => $v->attributeValues->mapWithKeys(fn (AttributeValue $val) => [$val->attribute->slug => $val->slug])->all(),
                'label' => $v->attributeValues->pluck('label')->implode(' / ') ?: null,
                'price' => Money::toArray($v->currentPrice()),
                'regular_price' => Money::toArray($v->regular_price),
                'sale_ends_at' => $v->saleActive() ? $v->sale_ends_at?->toIso8601ZuluString() : null,
                'availability' => $v->stock_status->value,
                // Business settings → max quantity per item (owner decision 2026-12-13).
                'max_qty' => $maxQty,
                'image_id' => $p->images->firstWhere('variant_id', $v->id)?->id,
            ])->values()->all(),
            // Prices are VAT-exclusive; VAT is added at checkout (D-12).
            'vat' => ['rate' => $vat?->percent() ?? '0', 'included_in_price' => false],
            'bundle_items' => $p->type === ProductType::Bundle
                ? $p->bundleItems->map(fn (BundleItem $b) => [
                    'product_name' => $b->componentVariant->product->name,
                    'variant_label' => $b->componentVariant->attributeValues->pluck('label')->implode(' / ') ?: null,
                    'quantity' => $b->quantity,
                ])->values()->all()
                : null,
            'related' => array_map(fn (Product $r) => ProductPayload::card($r), $this->related),
            'upsells' => array_map(fn (Product $r) => ProductPayload::card($r), $this->linked['upsells'] ?? []),
            // Bought together at normal prices: no bundle discount.
            // variant_id is set only for one-variant products, which can be added straight from the box.
            'frequently_bought_together' => array_map(fn (Product $r) => [
                ...ProductPayload::card($r),
                'variant_id' => $r->variants->count() === 1 ? $r->variants->first()?->id : null,
            ], $this->linked['frequently_bought_together'] ?? []),
            'seo' => [
                'title' => $seo?->meta_title ?: $p->name,
                'description' => $seo?->meta_description ?: $p->short_description,
                'canonical' => $seo?->canonical_url ?: config('store.storefront_url').$p->url(),
                'keywords' => array_values(array_filter((array) ($seo?->meta_keywords ?? []), 'is_string')),
                'robots' => $seo?->robots ?: 'index,follow',
                'og_title' => $seo?->og_title ?: null,
                'og_description' => $seo?->og_description ?: null,
            ],
            'content' => [
                'intro_html' => RichText::clean($p->intro_html),
                'bottom_html' => RichText::clean($p->bottom_content_html),
                'faqs' => $p->faqs->where('is_active', true)
                    ->map(fn (Faq $f) => ['question' => $f->question, 'answer_html' => RichText::clean($f->answer_html) ?? ''])
                    ->values()->all(),
            ],
            // Tabs: this product's own text, else the store-wide page from Business settings; null hides the tab.
            'tabs' => [
                'shipping_return' => $this->tab($p->shipping_return_html, BusinessSettings::PRODUCT_SHIPPING_PAGE),
                'warranty' => $this->tab($p->warranty_html, BusinessSettings::PRODUCT_WARRANTY_PAGE),
            ],
            // Approved reviews from verified buyers only; null when there are none. Never fabricated.
            'rating' => ProductPayload::rating($p),
        ];
    }

    /**
     * Variation attributes with only the values used by active variants.
     *
     * @return list<array<string, mixed>>
     */
    private function variationAttributes(): array
    {
        $values = $this->resource->variants->flatMap(fn (ProductVariant $v) => $v->attributeValues)->unique('id');

        return $values->groupBy('attribute_id')
            ->map(function ($group) {
                $attribute = $group->first()->attribute;

                return [
                    'slug' => $attribute->slug,
                    'name' => $attribute->name,
                    'display' => $attribute->display_type->value,
                    'sort' => $attribute->sort_order,
                    'values' => $group->sortBy('sort_order')->map(fn (AttributeValue $v) => array_filter([
                        'slug' => $v->slug,
                        'label' => $v->label,
                        'swatch' => $v->swatch_hex,
                    ], fn ($x) => $x !== null))->values()->all(),
                ];
            })
            ->sortBy('sort')
            ->map(fn (array $a) => array_diff_key($a, ['sort' => true]))
            ->values()->all();
    }

    /**
     * Descriptive details, e.g. [{ name: "Material", value: "Cotton" }].
     *
     * @return list<array{name: string, value: string}>
     */
    private function specifications(): array
    {
        return $this->resource->attributeValues
            ->groupBy('attribute_id')
            ->map(fn ($group) => [
                'name' => $group->first()->attribute->name,
                'value' => $group->sortBy('sort_order')->pluck('label')->implode(', '),
                'sort' => $group->first()->attribute->sort_order,
            ])
            ->sortBy('sort')
            ->map(fn (array $s) => ['name' => $s['name'], 'value' => $s['value']])
            ->values()->all();
    }

    /**
     * @return array{html: string, page_url: string|null}|null
     */
    private function tab(?string $own, string $settingKey): ?array
    {
        $html = RichText::clean($own);
        if ($html !== null && trim(strip_tags($html)) !== '') {
            return ['html' => $html, 'page_url' => null];
        }
        $page = app(BusinessSettings::class)->page($settingKey);
        $html = RichText::clean($page?->body_html);

        return $page === null || $html === null || trim(strip_tags($html)) === '' ? null : ['html' => $html, 'page_url' => $page->url()];
    }
}
