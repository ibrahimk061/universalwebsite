<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $attribute_set_id
 * @property int $attribute_id
 * @property bool $show_on_card
 * @property bool $show_in_specs
 * @property int $sort_order
 */
class AttributeSetItem extends Model
{
    protected $fillable = ['attribute_id', 'show_on_card', 'show_in_specs', 'sort_order'];

    protected $attributes = ['show_on_card' => false, 'show_in_specs' => true, 'sort_order' => 0];

    protected function casts(): array
    {
        return ['show_on_card' => 'boolean', 'show_in_specs' => 'boolean', 'sort_order' => 'integer'];
    }

    public function attributeSet(): BelongsTo
    {
        return $this->belongsTo(AttributeSet::class);
    }

    public function attribute(): BelongsTo
    {
        return $this->belongsTo(Attribute::class);
    }
}
