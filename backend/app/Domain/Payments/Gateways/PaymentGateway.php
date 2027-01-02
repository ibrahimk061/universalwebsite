<?php

namespace App\Domain\Payments\Gateways;

use App\Domain\Payments\Models\Payment;

interface PaymentGateway
{
    /** Registers the payment with the gateway; returns where to send the customer. */
    public function start(Payment $payment, string $callbackUrl): GatewayCheckout;

    /**
     * Called when the customer comes back. Asks the gateway's API for the
     * real result; the query string only says which payment to ask about.
     *
     * @param  array<string, mixed>  $query
     */
    public function complete(Payment $payment, array $query): GatewayResult;

    /** Asks the gateway again for a payment whose customer never came back. */
    public function check(Payment $payment): GatewayResult;

    /** Short connection test for the admin (no money moves). */
    public function ping(): string;
}
