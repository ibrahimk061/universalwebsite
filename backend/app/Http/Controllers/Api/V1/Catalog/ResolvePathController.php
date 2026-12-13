<?php

namespace App\Http\Controllers\Api\V1\Catalog;

use App\Domain\Catalog\Queries\CategoryTree;
use App\Domain\Routing\Services\RedirectManager;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * GET /resolve?path=/baby/clothing/ — tells the storefront what a
 * root-level path is. Products and pages join when those modules land.
 */
class ResolvePathController extends Controller
{
    public function __construct(
        private readonly CategoryTree $categories,
        private readonly RedirectManager $redirects,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $request->validate(['path' => ['required', 'string', 'max:255']]);
        $path = trim(mb_strtolower($request->string('path')->toString()), '/');

        if ($path === '' || substr_count($path, '/') > 2) {
            throw new NotFoundHttpException;
        }

        $category = $this->categories->findVisibleByPath($path);
        if ($category !== null) {
            return response()->json(['data' => ['type' => 'category', 'path' => $category->path, 'id' => $category->id]]);
        }

        $redirect = $this->redirects->find($path);
        if ($redirect !== null) {
            $redirect->increment('hits');

            return response()->json(['data' => [
                'type' => 'redirect',
                'redirect_to' => '/'.$redirect->to_path.'/',
                'status' => $redirect->status_code,
            ]]);
        }

        throw new NotFoundHttpException;
    }
}
