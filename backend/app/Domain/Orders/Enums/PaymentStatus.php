<?php

namespace App\Domain\Orders\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    /** Part paid online (e.g. the delivery charge in advance); the rest is collected on delivery. */
    case PartiallyPaid = 'partially_paid';
    case Paid = 'paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';
    case Failed = 'failed';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function color(): string
    {
        return match ($this) {
            self::Paid => 'success',
            self::Unpaid => 'warning',
            self::PartiallyPaid => 'info',
            default => 'danger',
        };
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
