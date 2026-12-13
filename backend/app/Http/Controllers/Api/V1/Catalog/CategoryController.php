<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Catalog\Queries\ProductListing;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CategoryDetailResource;
use App\Http\Resources\Api\V1\CategoryNodeResource;
use App\Http\Resources\Api\V1\ProductCardResource;
use App\Http\Resources\Api\V1\ProductPayload;
use App\Support\Money\Money;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CategoryController extends Controller
{
    public function __construct(
        private readonly CategoryTree $categories,
        private readonly ProductListing $listing,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return CategoryNodeResource::collection($this->categories->tree());
    }

    public function show(string $path): CategoryDetailResource
    {
        $category = $this->categories->findVisibleByPath(trim(mb_strtolower($path), '/'));

        if ($category === null) {
            throw new NotFoundHttpException;
        }

        $category->load(['seo', 'faqs']);

        $page = $this->listing->paginate(['category' => $category, 'per_page' => 24]);
        $listing = [
            'products' => ProductCardResource::collection($page->getCollection())->resolve(),
            'products_meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'filters' => $this->listing->filtersFor($category),
            'price_table' => $category->show_price_table ? $this->priceTable($category) : null,
        ];

        return new CategoryDetailResource($category, $this->categories->breadcrumb($category), $listing);
    }

    /**
     * Live rows built from current prices and stock status (max 50).
     *
     * @return list<array<string, mixed>>
     */
    private function priceTable(Category $category): array
    {
        return $this->listing->query(['category' => $category, 'sort' => 'price_asc'])
            ->with(['variants' => fn ($q) => $q->where('is_active', true)])
            ->limit(50)
            ->get()
            ->map(fn (Product $p) => [
                'name' => $p->name,
                'url' => $p->url(),
                'price' => Money::toArray((int) $p->min_price),
                'availability' => ProductPayload::availability($p->variants),
            ])->all();
    }
}
