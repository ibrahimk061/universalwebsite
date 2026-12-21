<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Catalog\Queries\ProductListing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Catalog\ProductIndexRequest;
use App\Http\Resources\Api\V1\ProductCardResource;
use App\Http\Resources\Api\V1\ProductDetailResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductListing $listing,
        private readonly CategoryTree $categories,
    ) {}

    public function index(ProductIndexRequest $request): AnonymousResourceCollection
    {
        $filters = $request->filters();
        if ($request->filled('category')) {
            $filters['category'] = $this->categories->findVisibleByPath(trim(mb_strtolower((string) $request->input('category')), '/'))
                ?? throw new NotFoundHttpException;
        }

        return ProductCardResource::collection($this->listing->paginate($filters));
    }

    public function show(string $slug): ProductDetailResource
    {
        $product = Product::query()->published()
            ->where('slug', mb_strtolower($slug))
            ->with([
                ...ProductListing::cardRelations(),
                'variants' => fn ($q) => $q->where('is_active', true)->with('attributeValues.attribute'),
                'attributeValues.attribute',
                'bundleItems.componentVariant.product',
                'bundleItems.componentVariant.attributeValues',
                'faqs',
                'seo',
            ])
            ->first();

        if ($product === null || $product->variants->isEmpty()) {
            throw new NotFoundHttpException;
        }

        $primary = $product->primary_category_id === null ? null : $this->categories->visible()->get($product->primary_category_id);
        $breadcrumb = $primary === null ? [] : $this->categories->breadcrumb($primary);

        // Related: other live products from the same (deepest) category, for shoppers and internal links.
        $related = $primary === null ? [] : $this->listing->query(['category' => $primary])
            ->whereKeyNot($product->id)->with(ProductListing::cardRelations())->latest('id')->limit(8)->get()->all();

        return new ProductDetailResource($product, $breadcrumb, $related);
    }
}
