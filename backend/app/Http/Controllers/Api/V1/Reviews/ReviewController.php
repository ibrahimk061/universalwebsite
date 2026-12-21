<?php

namespace App\Http\Controllers\Api\V1\Reviews;

use App\Domain\Catalog\Models\Product;
use App\Domain\Reviews\Enums\ReviewStatus;
use App\Domain\Reviews\Exceptions\ReviewRuleViolation;
use App\Domain\Reviews\Models\ProductReview;
use App\Domain\Reviews\Services\ReviewService;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Reviews\StoreReviewRequest;
use App\Http\Resources\Api\V1\ProductPayload;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ReviewController extends Controller
{
    public function __construct(private readonly ReviewService $reviews) {}

    /** GET /products/{slug}/reviews: approved reviews, newest first (10 per page), plus the summary. */
    public function index(Request $request, string $slug): JsonResponse
    {
        $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $product = Product::query()->published()->where('slug', mb_strtolower($slug))->first() ?? throw new NotFoundHttpException;

        $page = ProductReview::query()->with('author:id,name')
            ->where('product_id', $product->id)->where('status', ReviewStatus::Approved->value)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(10, ['*'], 'page', $request->integer('page', 1));
        $distribution = ProductReview::query()->where('product_id', $product->id)->where('status', ReviewStatus::Approved->value)
            ->selectRaw('rating, count(*) as c')->groupBy('rating')->pluck('c', 'rating');

        return response()->json([
            'data' => $page->getCollection()->map(fn (ProductReview $r) => [
                'id' => $r->id,
                'author' => $r->authorDisplayName(),
                'verified_buyer' => true,
                'rating' => $r->rating,
                'title' => $r->title,
                'body' => $r->body,
                'created_at' => $r->created_at->toIso8601ZuluString(),
            ])->values(),
            'summary' => [
                ...(ProductPayload::rating($product) ?? ['average' => null, 'count' => 0]),
                'distribution' => array_map(fn (int $star) => (int) ($distribution[$star] ?? 0), [5 => 5, 4 => 4, 3 => 3, 2 => 2, 1 => 1]),
            ],
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ])->header('Cache-Control', 'public, max-age=60');
    }

    /** GET /me/reviewable: delivered products the customer can still review. */
    public function reviewable(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->reviews->reviewable($this->customer($request))
                ->map(fn (Product $p) => ['id' => $p->id, 'name' => $p->name, 'url' => $p->url()])->values(),
        ]);
    }

    /** POST /me/reviews: submit a review; it stays hidden until staff approve it. */
    public function store(StoreReviewRequest $request): JsonResponse
    {
        try {
            $review = $this->reviews->submit($this->customer($request), $request->validated());
        } catch (ReviewRuleViolation $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }

        return response()->json(['data' => ['id' => $review->id, 'status' => $review->status->value]], 201);
    }

    private function customer(Request $request): User
    {
        /** @var User $user guaranteed by auth:sanctum + EnsureActiveCustomer */
        $user = $request->user();

        return $user;
    }
}
