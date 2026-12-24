<?php

namespace App\Domain\Shipping\Couriers;

use RuntimeException;

/** A courier API call failed; the message is safe to show to staff. */
class CourierException extends RuntimeException {}
