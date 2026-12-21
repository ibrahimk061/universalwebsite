<?php

namespace App\Domain\Integrations\Jobs;

use App\Domain\Integrations\Services\ServerTracking;
use App\Domain\Orders\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** GA4 Measurement Protocol refund (whole order when $amount is null). */
class SendGa4Refund implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly int $orderId, public readonly ?int $amount) {}

    public function handle(ServerTracking $tracking): void
    {
        $order = Order::query()->find($this->orderId);
        if ($order !== null) {
            $tracking->sendGa4Refund($order, $this->amount);
        }
    }
}
