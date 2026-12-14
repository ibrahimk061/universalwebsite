<?php

namespace App\Domain\Appearance\Support;

use App\Domain\Appearance\Exceptions\AppearanceRuleViolation;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Content\Models\Page;
use Illuminate\Support\Collection;

/**
 * Menu locations and items (docs/THEME_SYSTEM.md §2). Items link to a
 * category, a product or a custom URL, nest up to 3 levels, and are
 * resolved to live URLs for the storefront; hidden or unpublished targets
 * are left out.
 */
final class Menus
{
    public const MAX_DEPTH = 3;

    public const MAX_ITEMS = 80;

    /** location => [label, has a style choice] */
    public const LOCATIONS = [
        'primary' => ['Primary navigation', true],
        'top_bar' => ['Top bar', false],
        'header_cta' => ['Header buttons', false],
        'mobile' => ['Mobile menu', true],
        'footer_1' => ['Footer column 1', false],
        'footer_2' => ['Footer column 2', false],
        'footer_3' => ['Footer column 3', false],
    ];

    public const TYPES = ['category' => 'Category', 'product' => 'Product', 'page' => 'Page', 'custom' => 'Custom link'];

    /**
     * Validates admin input and returns the stored shape.
     *
     * @param  array<string, mixed>  $input  location => {active, style, title, items}
     * @param  array<string, string>  $styles  menu styles the theme offers
     * @return array<string, array<string, mixed>>
     */
    public static function normalise(array $input, array $styles): array
    {
        $menus = [];
        foreach (self::LOCATIONS as $location => [$label, $hasStyle]) {
            $raw = (array) ($input[$location] ?? []);
            $count = 0;
            $style = $raw['style'] ?? null;
            if ($hasStyle && $style !== null && $style !== '' && ! array_key_exists((string) $style, $styles)) {
                throw new AppearanceRuleViolation('Choose a menu style the theme offers.', "menus.{$location}.style");
            }
            $menus[$location] = [
                'active' => (bool) ($raw['active'] ?? false),
                'title' => self::text($raw['title'] ?? null, 60, "menus.{$location}.title"),
                'style' => $hasStyle && is_string($style) && $style !== '' ? $style : null,
                'items' => self::items((array) ($raw['items'] ?? []), 1, $count, "menus.{$location}.items"),
            ];
        }

        return $menus;
    }

    /**
     * Storefront shape: only active locations, live targets and real URLs.
     *
     * @param  array<string, mixed>  $menus
     * @return array<string, array<string, mixed>>
     */
    public static function resolve(array $menus): array
    {
        $categories = app(CategoryTree::class)->visible();
        $productIds = [];
        $collect = function (array $items) use (&$collect, &$productIds): void {
            foreach ($items as $item) {
                if (($item['type'] ?? null) === 'product' && isset($item['target_id'])) {
                    $productIds[] = (int) $item['target_id'];
                }
                $collect((array) ($item['children'] ?? []));
            }
        };
        foreach ($menus as $menu) {
            $collect((array) ($menu['items'] ?? []));
        }
        $products = $productIds === [] ? collect()
            : Product::query()->published()->whereIn('id', array_unique($productIds))->get(['id', 'name', 'slug'])->keyBy('id');
        // Content pages are few; drafts are left out so their links disappear.
        $pages = Page::query()->published()->get(['id', 'title', 'slug'])->keyBy('id');

        $out = [];
        foreach ($menus as $location => $menu) {
            if (! array_key_exists((string) $location, self::LOCATIONS) || ! ($menu['active'] ?? false)) {
                continue;
            }
            $out[$location] = [
                'title' => $menu['title'] ?? null,
                'style' => $menu['style'] ?? null,
                'items' => self::resolveItems((array) ($menu['items'] ?? []), 1, $categories, $products, $pages),
            ];
        }

        return $out;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<array<string, mixed>>
     */
    private static function items(array $items, int $depth, int &$count, string $field): array
    {
        if ($items !== [] && $depth > self::MAX_DEPTH) {
            throw new AppearanceRuleViolation('Menus can be at most 3 levels deep.', $field);
        }
        $out = [];
        foreach (array_values($items) as $i => $raw) {
            $raw = (array) $raw;
            $path = "{$field}.{$i}";
            if (++$count > self::MAX_ITEMS) {
                throw new AppearanceRuleViolation('A menu can have at most '.self::MAX_ITEMS.' links.', $field);
            }
            $type = $raw['type'] ?? null;
            if (! is_string($type) || ! array_key_exists($type, self::TYPES)) {
                throw new AppearanceRuleViolation('Choose what this link points to.', "{$path}.type");
            }
            $item = [
                'type' => $type, 'target_id' => null, 'url' => null,
                'label' => self::text($raw['label'] ?? null, 60, "{$path}.label"),
                'new_tab' => (bool) ($raw['new_tab'] ?? false),
                'include_children' => false,
            ];
            if ($type === 'custom') {
                if ($item['label'] === null) {
                    throw new AppearanceRuleViolation('A custom link needs a label.', "{$path}.label");
                }
                if (! SafeUrl::isValid($raw['url'] ?? null)) {
                    throw new AppearanceRuleViolation('Enter a link starting with /, https://, mailto: or tel:.', "{$path}.url");
                }
                $item['url'] = trim((string) $raw['url']);
            } else {
                $id = (int) ($raw['target_id'] ?? 0);
                $exists = match ($type) {
                    'category' => Category::query()->whereKey($id)->exists(),
                    'page' => Page::query()->whereKey($id)->exists(),
                    default => Product::query()->whereKey($id)->exists(),
                };
                if (! $exists) {
                    throw new AppearanceRuleViolation('Choose a '.strtolower(self::TYPES[$type]).'.', "{$path}.target_id");
                }
                $item['target_id'] = $id;
                $item['include_children'] = $type === 'category' && (bool) ($raw['include_children'] ?? false);
            }
            $item['children'] = self::items((array) ($raw['children'] ?? []), $depth + 1, $count, "{$path}.children");
            $out[] = $item;
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, Page>  $pages
     * @return list<array<string, mixed>>
     */
    private static function resolveItems(array $items, int $depth, $categories, $products, $pages): array
    {
        $out = [];
        foreach ($items as $item) {
            $label = $item['label'] ?? null;
            $url = null;
            $children = $depth < self::MAX_DEPTH ? self::resolveItems((array) ($item['children'] ?? []), $depth + 1, $categories, $products, $pages) : [];
            switch ($item['type'] ?? null) {
                case 'category':
                    $category = $categories->get((int) $item['target_id']);
                    if ($category === null) {
                        continue 2;
                    }
                    $label ??= $category->name;
                    $url = $category->url();
                    if (($item['include_children'] ?? false) && $children === []) {
                        $children = self::categoryChildren($category->id, $depth + 1, $categories);
                    }
                    break;
                case 'product':
                    $product = $products->get((int) $item['target_id']);
                    if ($product === null) {
                        continue 2;
                    }
                    $label ??= $product->name;
                    $url = $product->url();
                    break;
                case 'page':
                    $page = $pages->get((int) $item['target_id']);
                    if ($page === null) {
                        continue 2;
                    }
                    $label ??= $page->title;
                    $url = $page->url();
                    break;
                case 'custom':
                    $url = $item['url'];
                    break;
                default:
                    continue 2;
            }
            $out[] = ['label' => (string) $label, 'url' => (string) $url, 'new_tab' => (bool) ($item['new_tab'] ?? false), 'children' => $children];
        }

        return $out;
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return list<array<string, mixed>>
     */
    private static function categoryChildren(int $parentId, int $depth, $categories): array
    {
        if ($depth > self::MAX_DEPTH) {
            return [];
        }

        return $categories->filter(fn (Category $c) => $c->parent_id === $parentId)
            ->map(fn (Category $c) => [
                'label' => $c->name, 'url' => $c->url(), 'new_tab' => false,
                'children' => self::categoryChildren($c->id, $depth + 1, $categories),
            ])->values()->all();
    }

    private static function text(mixed $value, int $max, string $field): ?string
    {
        if ($value === null) {
            return null;
        }
        $value = trim(strip_tags((string) $value));
        if (mb_strlen($value) > $max) {
            throw new AppearanceRuleViolation("Use up to {$max} characters.", $field);
        }

        return $value === '' ? null : $value;
    }
}
