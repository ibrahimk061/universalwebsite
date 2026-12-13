<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Catalog\Queries\ProductListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Catalog\SearchRequest;
use App\Http\Requests\Api\V1\Catalog\SearchSuggestRequest;
use App\Http\Resources\Api\V1\ProductCardResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Storefront product search (docs/API_CONTRACT.md §2). Plain database search
 * over product name, SKU, brand and category (ADR-9); every word must match.
 */
class SearchController extends Controller
{
    private const SUGGEST_LIMIT = 8;

    private const SUGGEST_CATEGORIES = 3;

    public function __construct(
        private readonly ProductListing $listing,
        private readonly CategoryTree $categories,
    ) {}

    public function index(SearchRequest $request): AnonymousResourceCollection
    {
        $filters = $request->filters();

        return ProductCardResource::collection($this->listing->paginate($filters))
            ->additional(['meta' => ['query' => $filters['q']]]);
    }

    public function suggest(SearchSuggestRequest $request): JsonResponse
    {
        $words = ProductListing::searchWords($request->term());
        $phrase = implode(' ', $words);

        $categories = $this->categories->visible()
            ->filter(fn (Category $c) => str_contains(mb_strtolower($c->name), $phrase))
            ->sortBy(fn (Category $c) => [str_starts_with(mb_strtolower($c->name), $phrase) ? 0 : 1, $c->depth, $c->name])
            ->take(self::SUGGEST_CATEGORIES)
            ->map(fn (Category $c) => ['type' => 'category', 'label' => $c->name, 'url' => '/'.$c->path.'/'])
            ->values();

        $products = $this->listing->query(['q' => $phrase, 'sort' => 'relevance'])
            ->limit(self::SUGGEST_LIMIT - $categories->count())
            ->get(['products.id', 'products.name', 'products.slug'])
            ->map(fn (Product $p) => ['type' => 'product', 'label' => $p->name, 'url' => $p->url()]);

        return response()->json(['data' => $categories->concat($products)->values()]);
    }
}
