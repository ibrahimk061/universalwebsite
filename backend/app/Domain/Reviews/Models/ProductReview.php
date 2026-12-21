<?php

namespace App\Domain\Reviews\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Orders\Models\OrderItem;
use App\Domain\Reviews\Enums\ReviewStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A customer's review of a product they received. Staff approve or reject it;
 * they never write or edit the text.
 *
 * @property int $id
 * @property int $product_id
 * @property int $user_id
 * @property int|null $order_item_id
 * @property int $rating
 * @property string|null $title
 * @property string $body
 * @property ReviewStatus $status
 * @property int|null $moderated_by
 * @property Carbon|null $moderated_at
 * @property Carbon $created_at
 */
class ProductReview extends Model
{
    /** Every column is set by ReviewService. */
    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'status' => ReviewStatus::class,
            'moderated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderated_by');
    }

    /** @return BelongsTo<OrderItem, $this> */
    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    /** Public name: first name and last initial ("Rina K."), so full names are not published. */
    public function authorDisplayName(): string
    {
        $parts = preg_split('/\s+/u', trim((string) $this->author?->name)) ?: [];
        $parts = array_values(array_filter($parts, fn ($p) => $p !== ''));
        if ($parts === []) {
            return 'Customer';
        }
        $first = $parts[0];

        return count($parts) > 1 ? $first.' '.mb_strtoupper(mb_substr((string) end($parts), 0, 1)).'.' : $first;
    }
}
