<?php

namespace App\Domain\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A named group of attributes for one kind of product (e.g. Baby clothing:
 * Size, Colour, Material; Book: Author, Publisher, ISBN). Categories point to
 * a set, and the product form shows its attributes.
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 */
class AttributeSet extends Model
{
    protected $fillable = ['name', 'slug'];

    public function items(): HasMany
    {
        return $this->hasMany(AttributeSetItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
