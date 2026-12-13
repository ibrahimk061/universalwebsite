<?php

namespace App\Domain\Orders\Enums;

enum FulfilmentStatus: string
{
    case Unfulfilled = 'unfulfilled';
    case Packed = 'packed';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Returned = 'returned';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    public function color(): string
    {
        return match ($this) {
            self::Delivered => 'success',
            self::Returned => 'danger',
            self::Unfulfilled => 'gray',
            default => 'info',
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
