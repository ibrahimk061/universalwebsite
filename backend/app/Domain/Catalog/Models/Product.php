<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Enums\ProductType;
use App\Domain\Content\Models\Faq;
use App\Domain\Content\Models\SeoMetadata;
use App\Domain\Shipping\Models\ShippingClass;
use App\Domain\Tax\Models\VatRate;
use App\Support\Html\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

/**
 * Every product has at least one variant (a simple product or bundle has
 * exactly one). Structural changes go through ProductService.
 *
 * @property int $id
 * @property ProductType $type
 * @property string $name
 * @property string $slug
 * @property string $product_code
 * @property int|null $brand_id
 * @property int|null $primary_category_id
 * @property int|null $attribute_set_id
 * @property int|null $shipping_class_id
 * @property int|null $vat_rate_id null = store default
 * @property string|null $short_description
 * @property string|null $intro_html
 * @property string|null $description_html
 * @property string|null $bottom_content_html
 * @property string|null $shipping_return_html
 * @property string|null $warranty_html
 * @property list<string>|null $key_features
 * @property list<array{title: string, rows: list<array{name: string, value: string}>}>|null $specification_groups
 * @property ProductStatus $status
 * @property bool $is_featured
 * @property bool $is_returnable false = "Not returnable" (D-9)
 * @property int|null $min_price
 * @property int|null $max_price
 * @property int $reviews_count
 * @property string|null $rating_avg approved reviews only
 */
class Product extends Model
{
    /** Set only by ProductService. */
    protected $guarded = ['id', 'type', 'slug', 'min_price', 'max_price', 'reviews_count', 'rating_avg', 'vat_rate_id'];

    protected $attributes = ['status' => 'draft', 'is_featured' => false, 'is_returnable' => true];

    protected function casts(): array
    {
        return [
            'type' => ProductType::class,
            'status' => ProductStatus::class,
            'is_featured' => 'boolean',
            'is_returnable' => 'boolean',
            'key_features' => 'array',
            'specification_groups' => 'array',
            'min_price' => 'integer',
            'max_price' => 'integer',
            'reviews_count' => 'integer',
            'rating_avg' => 'decimal:2',
            'shipping_class_id' => 'integer',
            'vat_rate_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Product $product) {
            $product->intro_html = RichText::clean($product->intro_html);
            $product->description_html = RichText::clean($product->description_html);
            $product->bottom_content_html = RichText::clean($product->bottom_content_html);
            $product->shipping_return_html = RichText::clean($product->shipping_return_html);
            $product->warranty_html = RichText::clean($product->warranty_html);
            $product->short_description = $product->short_description === null ? null : trim(strip_tags($product->short_description));
        });
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order')->orderBy('id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('sort_order')->orderBy('id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(ProductLink::class)->orderBy('sort_order')->orderBy('id');
    }

    /** Linked products of one kind, in staff order. */
    public function linkedProducts(ProductLinkType $type): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'product_links', 'product_id', 'linked_product_id')
            ->wherePivot('type', $type->value)->withPivot('sort_order')->orderByPivot('sort_order');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(ProductTag::class, 'product_product_tag')->orderBy('name');
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class);
    }

    public function primaryCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'primary_category_id');
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    public function vatRate(): BelongsTo
    {
        return $this->belongsTo(VatRate::class);
    }

    public function shippingClass(): BelongsTo
    {
        return $this->belongsTo(ShippingClass::class);
    }

    public function attributeSet(): BelongsTo
    {
        return $this->belongsTo(AttributeSet::class);
    }

    /** Attributes this product uses; pivot `is_variation` says which ones make variants. */
    public function productAttributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'product_attributes')
            ->withPivot(['is_variation', 'sort_order'])
            ->orderByPivot('sort_order');
    }

    /** Values of descriptive (non-variation) attributes, e.g. Material: Cotton. */
    public function attributeValues(): BelongsToMany
    {
        return $this->belongsToMany(AttributeValue::class, 'product_attribute_values');
    }

    public function bundleItems(): HasMany
    {
        return $this->hasMany(BundleItem::class, 'bundle_product_id')->orderBy('sort_order')->orderBy('id');
    }

    public function faqs(): MorphMany
    {
        return $this->morphMany(Faq::class, 'faqable')->orderBy('sort_order')->orderBy('id');
    }

    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }

    /** @param Builder<Product> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', ProductStatus::Active->value);
    }

    public function url(): string
    {
        return '/'.$this->slug.'/';
    }
}
