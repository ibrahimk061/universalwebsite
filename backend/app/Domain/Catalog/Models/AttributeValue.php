<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $attribute_id
 * @property string $label
 * @property string $slug
 * @property string|null $swatch_hex
 * @property int $sort_order
 */
class AttributeValue extends Model
{
    protected $fillable = ['label', 'slug', 'swatch_hex', 'sort_order'];

    protected $attributes = ['sort_order' => 0];

    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (AttributeValue $value) {
            $value->swatch_hex = $value->swatch_hex !== null && preg_match('/^#[0-9a-fA-F]{6}$/', $value->swatch_hex) === 1
                ? strtoupper($value->swatch_hex)
                : null;
        });
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }
}
