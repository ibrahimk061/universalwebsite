<?php

namespace App\Domain\Returns\Enums;

enum ReturnReason: string
{
    case Damaged = 'damaged';
    case WrongItem = 'wrong_item';
    case NotAsDescribed = 'not_as_described';
    case SizeOrFit = 'size_or_fit';
    case ChangedMind = 'changed_mind';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Damaged => 'Damaged or faulty',
            self::WrongItem => 'Wrong item sent',
            self::NotAsDescribed => 'Not as described',
            self::SizeOrFit => 'Size or fit',
            self::ChangedMind => 'Changed my mind',
            self::Other => 'Other',
        };
    }

    /** D-9: the delivery charge is refunded only when the shop sent a wrong or damaged item. */
    public function refundsDelivery(): bool
    {
        return in_array($this, [self::Damaged, self::WrongItem], true);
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
