<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Queries\CategoryTree;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\CategoryDetailResource;
use App\Http\Resources\Api\V1\CategoryNodeResource;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class CategoryController extends Controller
{
    public function __construct(private readonly CategoryTree $categories) {}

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

        return new CategoryDetailResource($category, $this->categories->breadcrumb($category));
    }
}
