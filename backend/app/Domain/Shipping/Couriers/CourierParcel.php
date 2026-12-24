<?php

namespace App\Domain\Shipping\Couriers;

/** What a courier needs to book one parcel. Amounts in paisa. */
final readonly class CourierParcel
{
    public function __construct(
        public string $invoice,
        public string $recipientName,
        public string $recipientPhone, // 01XXXXXXXXX
        public string $recipientAddress,
        public int $codAmount,
        public ?string $note = null,
        public ?string $district = null,
        public ?string $policeStation = null,
        public int $itemQuantity = 1,
    ) {}
}
