<?php

namespace App\Domain\Content\Models;

use App\Domain\Content\Enums\PageStatus;
use App\Support\Html\RichText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A content page at /{slug}/ (delivery, returns, privacy, terms, about …).
 * Slug changes go through PageService so the URL namespace and 301s stay right.
 *
 * @property int $id
 * @property string $title
 * @property string $slug
 * @property string|null $body_html
 * @property PageStatus $status
 */
class Page extends Model
{
    use LogsActivity;

    protected $fillable = ['title', 'body_html', 'status'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['status' => PageStatus::class];
    }

    protected static function booted(): void
    {
        static::saving(function (Page $page) {
            $page->title = trim(strip_tags($page->title));
            $page->body_html = RichText::clean($page->body_html);
        });
    }

    /** @param Builder<Page> $query */
    public function scopePublished(Builder $query): void
    {
        $query->where('status', PageStatus::Published->value);
    }

    public function faqs(): MorphMany
    {
        return $this->morphMany(Faq::class, 'faqable')->orderBy('sort_order')->orderBy('id');
    }

    public function seo(): MorphOne
    {
        return $this->morphOne(SeoMetadata::class, 'seoable');
    }

    public function url(): string
    {
        return '/'.$this->slug.'/';
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('content')
            ->logOnly(['title', 'slug', 'status'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }
}
