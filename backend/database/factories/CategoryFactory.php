<?php

namespace Database\Factories;

use App\Domain\Catalog\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Builds a top-level category row directly. Tests of URL rules should use
 * CategoryService, which also claims slugs and writes redirects.
 *
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        $slug = Str::slug(fake()->unique()->words(2, true));

        return [
            'name' => Str::title(str_replace('-', ' ', $slug)),
            'slug' => $slug,
            'depth' => 1,
            'path' => $slug,
            'is_active' => true,
        ];
    }
}
