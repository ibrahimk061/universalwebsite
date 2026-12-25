<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\PageStatus;
use App\Support\Html\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A blog article at /blog/{slug}/. Visible once it is Published and its
 * publish time has passed (a future time schedules it). Slug changes go
 * through BlogPostService so the old URL gets a 301.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $excerpt
 * @property string|null $body_html
 * @property string|null $image_path
 * @property string|null $image_alt
 * @property string|null $author_name
 * @property PageStatus $status
 * @property Carbon|null $published_at
 * @property Carbon|null $updated_at
 */
class BlogPost extends Model
{
    use LogsActivity;

    public const URL_PREFIX = 'blog';

    protected $fillable = ['title', 'excerpt', 'body_html', 'image_path', 'image_alt', 'author_name', 'status', 'published_at'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['status' => PageStatus::class, 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (BlogPost $post) {
            $post->title = trim(strip_tags($post->title));
            $post->body_html = RichText::clean($post->body_html);
        });
    }

    /** @param Builder<BlogPost> $query */
    public function scopeVisible(Builder $query): void
    {
        $query->where('status', PageStatus::Published->value)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    public function isVisible(): bool
    {
        return $this->status === PageStatus::Published && $this->published_at !== null && $this->published_at->lte(now());
    }

    public function faqs(): MorphMany
    {
        return $this->morphMany(Faq::class, 'faqable')->orderBy('sort_order')->orderBy('id');
    }

    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }

    public function path(): string
    {
        return self::URL_PREFIX.'/'.$this->slug;
    }

    public function url(): string
    {
        return '/'.$this->path().'/';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('content')
            ->logOnly(['title', 'slug', 'status', 'published_at'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
