<?php

namespace App\Domain\Catalog\Models;

use App\Domain\Catalog\Enums\AttributeDisplay;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Reusable product attribute (size, colour, age group, author, weight …).
 * Variation attributes generate variants; the rest are descriptive.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property AttributeDisplay $display_type
 * @property bool $is_variation
 * @property bool $is_filterable
 * @property int $sort_order
 */
class Attribute extends Model
{
    protected $fillable = ['name', 'slug', 'display_type', 'is_variation', 'is_filterable', 'sort_order'];

    protected $attributes = ['display_type' => 'select', 'is_variation' => false, 'is_filterable' => false, 'sort_order' => 0];

    protected function casts(): array
    {
        return [
            'display_type' => AttributeDisplay::class,
            'is_variation' => 'boolean',
            'is_filterable' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function values(): HasMany
    {
        return $this->hasMany(AttributeValue::class)->orderBy('sort_order')->orderBy('id');
    }
}
