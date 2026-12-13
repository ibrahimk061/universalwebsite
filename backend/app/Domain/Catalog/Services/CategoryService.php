<?php

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Exceptions\CategoryRuleViolation;
use App\Domain\Catalog\Models\AttributeSet;
use App\Domain\Catalog\Models\Category;
use App\Domain\Routing\Exceptions\SlugUnavailable;
use App\Domain\Routing\Services\RedirectManager;
use App\Domain\Routing\Services\SlugRegistry;
use Illuminate\Support\Facades\DB;

/**
 * All structural category changes (name, slug, parent, delete) go through here
 * so that depth, full paths, the root slug namespace and 301s stay consistent.
 */
final class CategoryService
{
    /** Columns an editor may set directly. depth/path are derived. */
    private const EDITABLE = [
        'name', 'slug', 'parent_id', 'intro_html', 'bottom_content_html',
        'show_price_table', 'image_path', 'image_alt', 'attribute_set_id', 'sort_order', 'is_active',
    ];

    private const PATH_MAX = 191;

    public function __construct(
        private readonly SlugRegistry $slugs,
        private readonly RedirectManager $redirects,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws CategoryRuleViolation
     */
    public function create(array $data): Category
    {
        return DB::transaction(function () use ($data) {
            $category = new Category;
            $category->fill($this->editable($data));
            $category->slug = $this->resolveSlug($data);

            $parent = $this->parent($category->parent_id);
            $this->assertDepth($parent, 0);
            $this->place($category, $parent);

            $category->save();

            if ($parent === null) {
                $this->claimRootSlug($category);
            }
            $this->redirects->pathIsLive($category->path);

            return $category;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws CategoryRuleViolation
     */
    public function update(Category $category, array $data): Category
    {
        return DB::transaction(function () use ($category, $data) {
            $category = Category::query()->lockForUpdate()->findOrFail($category->getKey());
            $oldPath = $category->path;
            $wasRoot = $category->parent_id === null;

            $category->fill($this->editable($data));
            if (array_key_exists('slug', $data) || array_key_exists('name', $data)) {
                $category->slug = $this->resolveSlug($data, $category->slug);
            }

            if ($category->isDirty('parent_id')) {
                $this->assertNotOwnDescendant($category, $category->parent_id);
            }

            $parent = $this->parent($category->parent_id);
            $this->assertDepth($parent, $category->subtreeHeight());
            $this->place($category, $parent);

            $category->save();

            $isRoot = $parent === null;
            if ($isRoot) {
                $this->claimRootSlug($category);
            } elseif ($wasRoot) {
                $this->slugs->release($category);
            }

            if ($category->path !== $oldPath) {
                $this->redirects->moved($oldPath, $category->path);
                $this->rebuildDescendants($category);
            }

            return $category;
        });
    }

    /**
     * @throws CategoryRuleViolation
     */
    public function delete(Category $category): void
    {
        DB::transaction(function () use ($category) {
            if ($category->children()->exists()) {
                throw new CategoryRuleViolation('Move or delete the sub-categories first.', 'parent_id');
            }
            if (DB::table('category_product')->where('category_id', $category->id)->exists()
                || DB::table('products')->where('primary_category_id', $category->id)->exists()) {
                throw new CategoryRuleViolation('Move the products in this category to another category first.', 'parent_id');
            }

            $this->slugs->release($category);
            $this->redirects->targetRemoved($category->path);
            $category->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function editable(array $data): array
    {
        $values = array_intersect_key($data, array_flip(self::EDITABLE));
        unset($values['slug']);

        if (array_key_exists('parent_id', $values)) {
            $values['parent_id'] = $values['parent_id'] === null || $values['parent_id'] === ''
                ? null : (int) $values['parent_id'];
        }

        if (array_key_exists('attribute_set_id', $values)) {
            $setId = $values['attribute_set_id'];
            $values['attribute_set_id'] = $setId === null || $setId === '' ? null : (int) $setId;
            if ($values['attribute_set_id'] !== null && ! AttributeSet::query()->whereKey($values['attribute_set_id'])->exists()) {
                throw new CategoryRuleViolation('The selected attribute set does not exist.', 'attribute_set_id');
            }
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function resolveSlug(array $data, ?string $current = null): string
    {
        $slug = isset($data['slug']) && is_string($data['slug']) && trim($data['slug']) !== ''
            ? mb_strtolower(trim($data['slug']))
            : ($current ?? SlugRegistry::suggest((string) ($data['name'] ?? '')));

        if ($slug === '') {
            throw new CategoryRuleViolation('Enter a URL slug: the name has no letters or numbers to build one from.', 'slug');
        }
        if (! SlugRegistry::isValidFormat($slug)) {
            throw new CategoryRuleViolation(SlugUnavailable::invalid($slug)->getMessage(), 'slug');
        }

        return $slug;
    }

    private function parent(?int $parentId): ?Category
    {
        if ($parentId === null) {
            return null;
        }

        $parent = Category::query()->find($parentId);
        if ($parent === null) {
            throw new CategoryRuleViolation('The selected parent category does not exist.', 'parent_id');
        }

        return $parent;
    }

    private function assertDepth(?Category $parent, int $subtreeHeight): void
    {
        $depth = ($parent?->depth ?? 0) + 1;

        if ($depth + $subtreeHeight > Category::MAX_DEPTH) {
            throw new CategoryRuleViolation(
                $subtreeHeight > 0
                    ? 'This move would put some sub-categories deeper than 3 levels.'
                    : 'Categories can be at most 3 levels deep (category → sub-category → child category).',
                'parent_id',
            );
        }
    }

    private function assertNotOwnDescendant(Category $category, ?int $newParentId): void
    {
        $cursor = $newParentId === null ? null : Category::query()->find($newParentId);

        while ($cursor !== null) {
            if ($cursor->id === $category->id) {
                throw new CategoryRuleViolation('A category cannot be moved inside itself or its own sub-categories.', 'parent_id');
            }
            $cursor = $cursor->parent;
        }
    }

    private function place(Category $category, ?Category $parent): void
    {
        $category->depth = ($parent?->depth ?? 0) + 1;
        $category->path = $parent === null ? $category->slug : $parent->path.'/'.$category->slug;

        if (strlen($category->path) > self::PATH_MAX) {
            throw new CategoryRuleViolation('The full URL is too long. Use a shorter slug.', 'slug');
        }

        $clash = Category::query()
            ->where('path', $category->path)
            ->when($category->exists, fn ($q) => $q->whereKeyNot($category->getKey()))
            ->exists();
        if ($clash) {
            throw new CategoryRuleViolation('Another category already uses this URL.', 'slug');
        }
    }

    private function claimRootSlug(Category $category): void
    {
        try {
            $this->slugs->claim($category->slug, $category);
        } catch (SlugUnavailable $e) {
            throw new CategoryRuleViolation($e->getMessage(), 'slug');
        }
    }

    private function rebuildDescendants(Category $category): void
    {
        foreach ($category->children()->lockForUpdate()->get() as $child) {
            $oldPath = $child->path;
            $this->place($child, $category);
            $child->save();
            $this->redirects->moved($oldPath, $child->path);
            $this->rebuildDescendants($child);
        }
    }
}
