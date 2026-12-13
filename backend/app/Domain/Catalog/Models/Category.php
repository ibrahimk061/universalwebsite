<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Content\Models\Faq;
use App\Domain\Content\Models\SeoMetadata;
use App\Support\Html\RichText;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Facades\DB;

/**
 * Up to 3 levels. `depth` and `path` are maintained by CategoryService;
 * never set them directly.
 *
 * @property int $id
 * @property int|null $parent_id
 * @property string $name
 * @property string $slug
 * @property int $depth
 * @property string $path
 * @property string|null $intro_html
 * @property string|null $bottom_content_html
 * @property bool $show_price_table
 * @property string|null $image_path
 * @property string|null $image_alt
 * @property int|null $attribute_set_id
 * @property int $sort_order
 * @property bool $is_active
 */
#[UseFactory(CategoryFactory::class)]
class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    public const MAX_DEPTH = 3;

    protected $guarded = ['id', 'depth', 'path'];

    protected $attributes = ['is_active' => true, 'sort_order' => 0, 'show_price_table' => false];

    protected function casts(): array
    {
        return [
            'depth' => 'integer',
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'show_price_table' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Category $category) {
            $category->intro_html = RichText::clean($category->intro_html);
            $category->bottom_content_html = RichText::clean($category->bottom_content_html);
        });
        // After commit, so a concurrent read cannot re-cache uncommitted data.
        static::saved(fn () => DB::afterCommit(fn () => CategoryTree::forget()));
        static::deleted(fn () => DB::afterCommit(fn () => CategoryTree::forget()));
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function attributeSet(): BelongsTo
    {
        return $this->belongsTo(AttributeSet::class);
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function faqs(): MorphMany
    {
        return $this->morphMany(Faq::class, 'faqable')->orderBy('sort_order')->orderBy('id');
    }

    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }

    /** @param Builder<Category> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function url(): string
    {
        return '/'.$this->path.'/';
    }

    /**
     * Height of the subtree below this category (0 = no children).
     */
    public function subtreeHeight(): int
    {
        $height = 0;
        foreach ($this->children()->get() as $child) {
            $height = max($height, 1 + $child->subtreeHeight());
        }

        return $height;
    }
}
