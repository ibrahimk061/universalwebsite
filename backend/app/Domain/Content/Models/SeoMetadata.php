<?php

namespace App\Domain\Content\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * @property string|null $meta_title
 * @property string|null $meta_description
 * @property string|null $robots
 * @property string|null $og_title
 * @property string|null $og_description
 * @property string|null $og_image_path
 */
class SeoMetadata extends Model
{
    protected $table = 'seo_metadata';

    public const ROBOTS_OPTIONS = ['index,follow', 'noindex,follow', 'noindex,nofollow'];

    protected $fillable = ['meta_title', 'meta_description', 'robots', 'og_title', 'og_description', 'og_image_path'];

    public function seoable(): MorphTo
    {
        return $this->morphTo();
    }
}
