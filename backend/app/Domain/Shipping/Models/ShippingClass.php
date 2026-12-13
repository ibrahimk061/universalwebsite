<?php

namespace App\Domain\Shipping\Models;

use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Groups products that cost the same to deliver (e.g. "Bulky", "Fragile").
 *
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 */
class ShippingClass extends Model
{
    protected $fillable = ['name', 'slug', 'description'];

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
