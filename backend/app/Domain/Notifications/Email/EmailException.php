<?php

namespace App\Domain\Notifications\Email;

use RuntimeException;

/** An email could not be sent. The message is safe to show staff (no keys). */
final class EmailException extends RuntimeException {}
