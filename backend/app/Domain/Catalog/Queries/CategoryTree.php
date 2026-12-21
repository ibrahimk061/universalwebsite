<?php

namespace App\Domain\Catalog\Queries;

use App\Domain\Catalog\Models\Category;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Visible categories for the storefront. A category is visible only if it
 * and every ancestor are active. The tree is cached and cleared on any
 * category change (Category model events).
 */
final class CategoryTree
{
    public const CACHE_KEY = 'catalog:category-tree:v2';

    /**
     * @return Collection<int, Category> visible categories keyed by id
     */
    public function visible(): Collection
    {
        // Cache plain arrays, not models: the cache refuses to unserialize objects
        // (config/cache.php serializable_classes = false), so cached models would
        // come back as __PHP_Incomplete_Class on file/database/redis stores.
        /** @var list<array<string, mixed>> $rows */
        $rows = Cache::remember(self::CACHE_KEY, now()->addMinutes(30), function () {
            $active = Category::query()
                ->active()
                ->orderBy('depth')->orderBy('sort_order')->orderBy('name')
                ->get(['id', 'parent_id', 'name', 'slug', 'depth', 'path', 'image_path', 'image_alt', 'sort_order'])
                ->keyBy('id');

            // Ordered by depth, so a parent is checked before its children.
            $visible = [];
            foreach ($active as $id => $category) {
                if ($category->parent_id === null || isset($visible[$category->parent_id])) {
                    $visible[$id] = $category->getAttributes();
                }
            }

            return array_values($visible);
        });

        return Category::hydrate($rows)->keyBy('id')->toBase();
    }

    /**
     * @return list<array{category: Category, children: list<mixed>}>
     */
    public function tree(): array
    {
        $visible = $this->visible();
        $byParent = $visible->groupBy(fn (Category $c) => $c->parent_id ?? 0);

        $build = function (int $parentId) use (&$build, $byParent): array {
            return $byParent->get($parentId, collect())
                ->map(fn (Category $c) => ['category' => $c, 'children' => $build($c->id)])
                ->values()
                ->all();
        };

        return $build(0);
    }

    public function findVisibleByPath(string $path): ?Category
    {
        $match = $this->visible()->first(fn (Category $c) => $c->path === $path);

        return $match === null ? null : Category::query()->find($match->id);
    }

    /**
     * @return list<Category> root first, ending with $category
     */
    public function breadcrumb(Category $category): array
    {
        $visible = $this->visible();
        $trail = [];
        $cursor = $visible->get($category->id);
        while ($cursor !== null) {
            array_unshift($trail, $cursor);
            $cursor = $cursor->parent_id === null ? null : $visible->get($cursor->parent_id);
        }

        return $trail;
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
