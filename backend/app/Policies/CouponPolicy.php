<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Promotions\Models\Coupon;
use App\Models\User;

/** Coupons change what customers pay, so they need prices.manage (Owner, Manager). */
class CouponPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can(Permission::PricesManage->value);
    }

    public function view(User $actor, Coupon $coupon): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, Coupon $coupon): bool
    {
        return $this->viewAny($actor);
    }

    public function delete(User $actor, Coupon $coupon): bool
    {
        return $this->viewAny($actor);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
