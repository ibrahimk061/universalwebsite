<?php

namespace App\Domain\Notifications\Jobs;

use App\Domain\Notifications\Services\OrderEmailNotifier;
use App\Domain\Orders\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOrderEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1; // the order_notifications row makes a retry a no-op anyway

    public function __construct(public readonly int $orderId, public readonly string $event) {}

    public function handle(OrderEmailNotifier $notifier): void
    {
        $order = Order::query()->with(['address', 'items', 'latestShipment'])->find($this->orderId);
        if ($order !== null) {
            $notifier->send($order, $this->event);
        }
    }
}
