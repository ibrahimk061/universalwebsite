<?php

namespace App\Domain\Orders\Services;

use App\Domain\Orders\Models\Order;

final readonly class PlacedOrder
{
    /** @param  string  $accessToken  plain guest lookup token; shown once, only its hash is stored */
    public function __construct(public Order $order, public string $accessToken) {}
}
