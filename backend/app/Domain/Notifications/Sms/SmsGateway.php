<?php

namespace App\Domain\Notifications\Sms;

interface SmsGateway
{
    /**
     * @param  string  $phone  E.164, e.g. +8801712345678
     *
     * @throws SmsException
     */
    public function send(string $phone, string $text): void;
}
