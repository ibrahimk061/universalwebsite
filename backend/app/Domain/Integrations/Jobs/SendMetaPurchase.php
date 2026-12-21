<?php

namespace App\Domain\Integrations\Jobs;

use App\Domain\Integrations\Services\ServerTracking;
use App\Domain\Orders\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Meta Conversions API Purchase for one order (retries; logged in Integrations → Sync logs). */
class SendMetaPurchase implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(public readonly int $orderId) {}

    public function handle(ServerTracking $tracking): void
    {
        $order = Order::query()->find($this->orderId);
        if ($order !== null) {
            $tracking->sendMetaPurchase($order);
        }
    }
}
