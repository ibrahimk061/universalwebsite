<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Content\Models\BlogPost;
use App\Domain\Content\Models\Page;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * GET /sitemap (docs/API_CONTRACT.md §2): every indexable public URL with
 * its last change, for the storefront's sitemap.xml. Only visible
 * categories, published products with an active variant, published pages
 * and visible blog posts; entries whose SEO robots setting says "noindex" are left out.
 */
class SitemapController extends Controller
{
    /** Sitemaps hold at most 50,000 URLs; the storefront splits beyond that later if ever needed. */
    private const MAX_PRODUCTS = 45000;

    public function __construct(private readonly CategoryTree $categories) {}

    public function __invoke(): JsonResponse
    {
        $visibleIds = $this->categories->visible()->keys();
        $noindex = fn ($q) => $q->where('robots', 'like', '%noindex%');

        $categories = Category::query()->whereIn('id', $visibleIds)
            ->whereDoesntHave('seo', $noindex)
            ->orderBy('path')
            ->get(['id', 'path', 'updated_at'])
            ->map(fn (Category $c) => ['url' => $c->url(), 'updated_at' => $c->updated_at?->toIso8601String()])
            ->values()->all();

        $products = Product::query()->published()
            ->whereHas('variants', fn ($q) => $q->where('is_active', true))
            ->whereDoesntHave('seo', $noindex)
            ->orderByDesc('updated_at')
            ->limit(self::MAX_PRODUCTS)
            ->get(['id', 'slug', 'updated_at'])
            ->map(fn (Product $p) => ['url' => $p->url(), 'updated_at' => $p->updated_at?->toIso8601String()])
            ->values()->all();

        $pages = Page::query()->published()
            ->whereDoesntHave('seo', $noindex)
            ->orderBy('slug')
            ->get(['id', 'slug', 'updated_at'])
            ->map(fn (Page $p) => ['url' => $p->url(), 'updated_at' => $p->updated_at?->toIso8601String()])
            ->values()->all();

        $posts = BlogPost::query()->visible()
            ->whereDoesntHave('seo', $noindex)
            ->orderByDesc('published_at')
            ->get(['id', 'slug', 'updated_at'])
            ->map(fn (BlogPost $p) => ['url' => $p->url(), 'updated_at' => $p->updated_at?->toIso8601String()])
            ->values()->all();

        return response()->json(['data' => ['categories' => $categories, 'products' => $products, 'pages' => $pages, 'posts' => $posts]])
            ->header('Cache-Control', 'public, max-age=300');
    }
}
