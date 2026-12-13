<?php

namespace App\Domain\Routing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A claimed root-level URL segment. Written only by SlugRegistry.
 *
 * @property string $slug
 * @property string $sluggable_type
 * @property int $sluggable_id
 */
class Slug extends Model
{
    protected $primaryKey = 'slug';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $guarded = [];

    public function sluggable(): MorphTo
    {
        return $this->morphTo();
    }
}
