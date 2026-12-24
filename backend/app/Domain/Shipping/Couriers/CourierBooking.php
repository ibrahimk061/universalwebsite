<?php

namespace App\Domain\Shipping\Couriers;

/** A courier's answer to a booking. */
final readonly class CourierBooking
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public string $consignmentId,
        public string $trackingCode,
        public ?string $status,
        public array $raw = [],
    ) {}
}
