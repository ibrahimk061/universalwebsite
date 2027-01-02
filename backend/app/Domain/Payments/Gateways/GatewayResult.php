<?php

namespace App\Domain\Payments\Gateways;

/**
 * The gateway's verified answer. $amount is what the gateway says was paid
 * (paisa), checked against the payment before anything is recorded.
 */
final readonly class GatewayResult
{
    public const PAID = 'paid';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const PENDING = 'pending';

    /** @param  array<string, mixed>  $raw  gateway answer without secrets */
    public function __construct(
        public string $status,
        public ?int $amount = null,
        public ?string $trxId = null,
        public ?string $reference = null,
        public ?string $payerAccount = null,
        public ?string $message = null,
        public array $raw = [],
    ) {}

    public static function pending(?string $message = null, array $raw = []): self
    {
        return new self(self::PENDING, message: $message, raw: $raw);
    }
}
