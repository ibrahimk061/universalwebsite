<?php

namespace App\Domain\Integrations\Enums;

enum IntegrationCategory: string
{
    case Courier = 'courier';
    case Payment = 'payment';
    case Sms = 'sms';
    case Email = 'email';
    case Messaging = 'messaging';
    case Marketing = 'marketing';

    public function label(): string
    {
        return match ($this) {
            self::Courier => 'Courier providers',
            self::Payment => 'Payment gateways',
            self::Sms => 'SMS gateways',
            self::Email => 'Email',
            self::Messaging => 'Messaging',
            self::Marketing => 'Marketing & tracking',
        };
    }
}
