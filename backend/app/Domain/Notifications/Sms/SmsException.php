<?php

namespace App\Domain\Notifications\Sms;

use RuntimeException;

/** An SMS gateway refused or could not be reached; the message is safe to log. */
class SmsException extends RuntimeException {}
