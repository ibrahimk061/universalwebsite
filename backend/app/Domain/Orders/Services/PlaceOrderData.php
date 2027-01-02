<?php

namespace App\Domain\Orders\Services;

/** Validated checkout input. Never carries prices: only what the customer saw (expected_total). */
final readonly class PlaceOrderData
{
    public function __construct(
        public string $name,
        public string $phone, // E.164
        public ?string $email,
        public string $district,
        public string $policeStation,
        public string $addressLine,
        public ?string $landmark,
        public int $shippingMethodId,
        public string $paymentMethod,
        public string $paymentPlan, // cod|advance|full
        public ?string $customerNote,
        public int $expectedTotal,
        public ?string $ipAddress = null,
        public ?string $userAgent = null,
    ) {}
}
