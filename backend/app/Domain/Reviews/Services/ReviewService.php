<?php

namespace App\Domain\Reviews\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Reviews\Enums\ReviewStatus;
use App\Domain\Reviews\Exceptions\ReviewRuleViolation;
use App\Domain\Reviews\Models\ProductReview;
use App\Models\User;
use App\Support\Storefront\StorefrontRevalidator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Product reviews (owner decision 2026-12-21):
 * - only a customer whose signed-in order containing the product was delivered may review it,
 *   once per product;
 * - every review waits for staff approval (reviews.manage) before it is shown;
 * - staff approve or reject, never edit the text;
 * - products.reviews_count / rating_avg always reflect approved reviews only.
 */
final class ReviewService
{
    public function __construct(private readonly StorefrontRevalidator $revalidator) {}

    /** The delivered order line that lets this customer review the product, if any. */
    public function verifiedPurchase(User $customer, int $productId): ?OrderItem
    {
        return OrderItem::query()
            ->where('product_id', $productId)
            ->whereHas('order', fn (Builder $q) => $q->where('user_id', $customer->id)->where('status', OrderStatus::Delivered->value))
            ->latest('id')
            ->first();
    }

    /**
     * Products from the customer's delivered orders that they have not reviewed yet.
     *
     * @return Collection<int, Product>
     */
    public function reviewable(User $customer): Collection
    {
        $productIds = OrderItem::query()
            ->whereNotNull('product_id')
            ->whereHas('order', fn (Builder $q) => $q->where('user_id', $customer->id)->where('status', OrderStatus::Delivered->value))
            ->whereNotIn('product_id', ProductReview::query()->where('user_id', $customer->id)->select('product_id'))
            ->distinct()->pluck('product_id');

        return Product::query()->published()->whereIn('id', $productIds)->orderBy('name')->get();
    }

    /**
     * @param  array{product_id: int, rating: int, title?: string|null, body: string}  $input
     */
    public function submit(User $customer, array $input): ProductReview
    {
        if ($customer->is_staff) {
            throw new ReviewRuleViolation('Staff accounts cannot post reviews.', 'product_id');
        }
        $product = Product::query()->published()->find($input['product_id'])
            ?? throw new ReviewRuleViolation('This product is not available.', 'product_id');
        $item = $this->verifiedPurchase($customer, $product->id)
            ?? throw new ReviewRuleViolation('You can review products from your delivered orders.', 'product_id');
        if (ProductReview::query()->where('user_id', $customer->id)->where('product_id', $product->id)->exists()) {
            throw new ReviewRuleViolation('You have already reviewed this product.', 'product_id');
        }

        $review = new ProductReview;
        $review->forceFill([
            'product_id' => $product->id,
            'user_id' => $customer->id,
            'order_item_id' => $item->id,
            'rating' => $input['rating'],
            'title' => self::plain($input['title'] ?? null),
            'body' => (string) self::plain($input['body']),
            'status' => ReviewStatus::Pending,
        ])->save();

        return $review;
    }

    public function approve(ProductReview $review, User $actor): void
    {
        $this->moderate($review, ReviewStatus::Approved, $actor);
    }

    public function reject(ProductReview $review, User $actor): void
    {
        $this->moderate($review, ReviewStatus::Rejected, $actor);
    }

    /** Recomputes the cached count and average from approved reviews. */
    public function refreshProductRating(int $productId): void
    {
        $stats = ProductReview::query()->where('product_id', $productId)->where('status', ReviewStatus::Approved->value)
            ->selectRaw('count(*) as c, avg(rating) as a')->first();
        $count = (int) ($stats->c ?? 0);
        Product::query()->whereKey($productId)->update([
            'reviews_count' => $count,
            'rating_avg' => $count > 0 ? round((float) $stats->a, 2) : null,
        ]);
    }

    private function moderate(ProductReview $review, ReviewStatus $status, User $actor): void
    {
        if (! ($actor->is_staff && $actor->is_active && $actor->can(Permission::ReviewsManage->value))) {
            throw new AuthorizationException('You cannot moderate reviews.');
        }
        if ($review->status === $status) {
            return;
        }
        DB::transaction(function () use ($review, $status, $actor) {
            $review->forceFill(['status' => $status, 'moderated_by' => $actor->id, 'moderated_at' => now()])->save();
            $this->refreshProductRating($review->product_id);
            activity('reviews')->performedOn($review)->causedBy($actor)
                ->withProperties(['product_id' => $review->product_id, 'rating' => $review->rating])
                ->log('Review '.$status->value);
        });
        $this->revalidator->revalidate(['products'], 'review '.$status->value);
    }

    /** Reviews are plain text: tags are stripped and whitespace tidied. */
    private static function plain(?string $value): ?string
    {
        $value = trim(preg_replace('/[ \t]+/u', ' ', strip_tags((string) $value)) ?? '');

        return $value === '' ? null : $value;
    }
}
