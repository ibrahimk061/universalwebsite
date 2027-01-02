<?php

namespace App\Domain\Payments\Gateways;

final readonly class GatewayCheckout
{
    public function __construct(public string $gatewayPaymentId, public string $redirectUrl) {}
}
