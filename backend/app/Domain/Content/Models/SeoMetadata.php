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
 * @property string|null $focus_keyphrase
 * @property list<string>|null $keyphrase_synonyms
 * @property list<string>|null $meta_keywords
 * @property string|null $canonical_url
 */
class SeoMetadata extends Model
{
    protected $table = 'seo_metadata';

    public const ROBOTS_OPTIONS = ['index,follow', 'noindex,follow', 'noindex,nofollow'];

    protected $fillable = [
        'meta_title', 'meta_description', 'robots', 'og_title', 'og_description', 'og_image_path',
        'focus_keyphrase', 'keyphrase_synonyms', 'meta_keywords', 'canonical_url', 'cornerstone',
    ];

    protected function casts(): array
    {
        return ['keyphrase_synonyms' => 'array', 'meta_keywords' => 'array', 'cornerstone' => 'boolean'];
    }

    public function seoable(): MorphTo
    {
        return $this->morphTo();
    }
}
