<?php

namespace App\Domain\Notifications\Email;

interface EmailGateway
{
    /** @throws EmailException */
    public function send(EmailMessage $message): void;
}
