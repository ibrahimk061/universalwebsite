<?php

namespace App\Domain\Orders\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Orders\Exceptions\OrderRuleViolation;
use App\Domain\Orders\Models\BlockedPhone;
use App\Models\User;
use App\Support\Phone\BangladeshPhone;
use Illuminate\Auth\Access\AuthorizationException;
use Spatie\Activitylog\CauserResolver;

/** Staff-managed phone block list (D-4). Requires orders.manage; every change is in the "orders" activity log. */
final class BlockedPhoneService
{
    public function __construct(private readonly CauserResolver $causers) {}

    /**
     * @param  array{phone?: string|null, reason?: string|null}  $data
     */
    public function block(array $data, User $actor): BlockedPhone
    {
        $this->authorize($actor);
        $phone = BangladeshPhone::normalize($data['phone'] ?? null)
            ?? throw new OrderRuleViolation('Enter a valid Bangladeshi mobile number, e.g. 01XXXXXXXXX.', 'phone');
        if (BlockedPhone::isBlocked($phone)) {
            throw new OrderRuleViolation('This number is already blocked.', 'phone');
        }

        return $this->asActor($actor, function () use ($phone, $data, $actor) {
            $row = new BlockedPhone(['phone' => $phone, 'reason' => filled($data['reason'] ?? null) ? trim((string) $data['reason']) : null]);
            $row->blocked_by = $actor->id;
            $row->save();

            return $row;
        });
    }

    public function unblock(BlockedPhone $row, User $actor): void
    {
        $this->authorize($actor);
        $this->asActor($actor, fn () => $row->delete());
    }

    private function authorize(User $actor): void
    {
        if (! $actor->is_staff || ! $actor->is_active || ! $actor->can(Permission::OrdersManage->value)) {
            throw new AuthorizationException('You cannot manage the phone block list.');
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function asActor(User $actor, callable $callback): mixed
    {
        $this->causers->setCauser($actor);
        try {
            return $callback();
        } finally {
            $this->causers->setCauser(null);
        }
    }
}
