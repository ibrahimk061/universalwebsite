<?php

namespace App\Domain\Orders\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case OnHold = 'on_hold';
    case Processing = 'processing';
    case Packed = 'packed';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Returned = 'returned';
    case Refunded = 'refunded';
    case Cancelled = 'cancelled';
    case Failed = 'failed';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending, self::OnHold => 'warning',
            self::Confirmed, self::Processing, self::Packed => 'info',
            self::Shipped => 'primary',
            self::Delivered => 'success',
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
