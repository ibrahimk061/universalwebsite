<?php

namespace App\Domain\Shipping\Couriers;

interface CourierGateway
{
    /** @throws CourierException */
    public function book(CourierParcel $parcel): CourierBooking;

    /** The courier's current status for a consignment. @throws CourierException */
    public function status(string $consignmentId): string;

    /** Cheap authenticated call for "Test connection". @throws CourierException */
    public function ping(): string;
}
