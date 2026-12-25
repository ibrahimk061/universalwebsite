<?php

namespace App\Domain\Notifications\Email;

final class EmailMessage
{
    /**
     * @param  list<string>  $to
     */
    public function __construct(
        public readonly array $to,
        public readonly string $subject,
        public readonly string $html,
        public readonly string $text,
    ) {}
}
