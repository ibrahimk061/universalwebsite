<?php

namespace App\Domain\Payments\Exceptions;

use RuntimeException;

/** A gateway or payment rule problem; the message is safe to show staff and customers. */
final class PaymentException extends RuntimeException {}
