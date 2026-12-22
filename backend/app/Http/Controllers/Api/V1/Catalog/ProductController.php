<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Enums\ProductLinkType;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Catalog\Queries\LinkedProducts;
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
        private readonly LinkedProducts $linked,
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

        // Related: staff-chosen first, else other live products from the same (deepest) category.
        $related = $this->linked->for([$product->id], ProductLinkType::Related);
        if ($related === [] && $primary !== null) {
            $related = $this->listing->query(['category' => $primary])
                ->whereKeyNot($product->id)->with(ProductListing::cardRelations())->latest('id')->limit(8)->get()->all();
        }

        return new ProductDetailResource($product, $breadcrumb, $related, [
            'upsells' => $this->linked->for([$product->id], ProductLinkType::Upsell),
            'frequently_bought_together' => $this->linked->for([$product->id], ProductLinkType::FrequentlyBoughtTogether, limit: 4),
        ]);
    }
}
