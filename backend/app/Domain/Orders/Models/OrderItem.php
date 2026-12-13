<?php

namespace App\Domain\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Snapshot of one ordered line (CLAUDE.md §5). Never recomputed from the catalog.
 *
 * @property int $id
 * @property int $order_id
 * @property int|null $product_id
 * @property int|null $product_variant_id
 * @property string $product_name
 * @property string|null $variant_label
 * @property string $sku
 * @property array<string, string>|null $attributes
 * @property int $unit_price_amount
 * @property int $quantity
 * @property int $discount_amount
 * @property int $vat_rate_bp
 * @property int $vat_amount
 * @property int $line_total_amount
 * @property list<array{sku: string, name: string, quantity: int}>|null $bundle_components
 */
class OrderItem extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'attributes' => 'array',
            'bundle_components' => 'array',
            'unit_price_amount' => 'integer',
            'quantity' => 'integer',
            'discount_amount' => 'integer',
            'vat_rate_bp' => 'integer',
            'vat_amount' => 'integer',
            'line_total_amount' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
