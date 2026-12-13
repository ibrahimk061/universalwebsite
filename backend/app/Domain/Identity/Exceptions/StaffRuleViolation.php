<?php

namespace App\Domain\Identity\Exceptions;

use DomainException;

/** A staff change that would break an access-control rule. Message is safe to show. */
class StaffRuleViolation extends DomainException {}
