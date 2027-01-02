<?php

namespace App\Domain\Payments\Models;

use App\Domain\Orders\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One payment attempt or cash collection for an order. Online payments are
 * marked paid only after the gateway's own API confirms them
 * (PaymentService::settle), never because the browser came back.
 *
 * @property int $id
 * @property int $order_id
 * @property string $gateway bkash|nagad|cash
 * @property string $purpose advance|full|collection
 * @property int $amount paisa
 * @property string $currency
 * @property string $status initiated|pending|paid|failed|cancelled
 * @property string|null $gateway_payment_id
 * @property string|null $gateway_trx_id
 * @property string|null $payer_account
 * @property string|null $return_url
 * @property string|null $failure_reason
 * @property array<string, mixed>|null $gateway_response
 * @property int|null $recorded_by
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 */
class Payment extends Model
{
    public const GATEWAY_LABELS = ['bkash' => 'bKash', 'nagad' => 'Nagad', 'cash' => 'Cash (courier / staff)'];

    public const PURPOSE_LABELS = ['advance' => 'Delivery charge in advance', 'full' => 'Full amount', 'collection' => 'Cash collected'];

    /** Statuses that can still turn into "paid" when the gateway is asked again. */
    public const OPEN = ['initiated', 'pending'];

    protected $guarded = ['id'];

    protected $hidden = ['return_url'];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'return_url' => 'encrypted',
            'gateway_response' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function gatewayLabel(): string
    {
        return self::GATEWAY_LABELS[$this->gateway] ?? $this->gateway;
    }
}
