<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;

/**
 * Staff accounts need `staff.manage`; customer accounts (later) need
 * `customers.*`. Accounts are never hard-deleted from the admin panel;
 * staff are deactivated so their audit history stays intact.
 */
class UserPolicy
{
    public function manageStaff(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can(Permission::StaffManage->value);
    }

    public function viewAny(User $actor): bool
    {
        return $this->manageStaff($actor);
    }

    public function view(User $actor, User $target): bool
    {
        return $target->is_staff
            ? $this->manageStaff($actor)
            : $actor->is_staff && $actor->can(Permission::CustomersView->value);
    }

    public function create(User $actor): bool
    {
        return $this->manageStaff($actor);
    }

    public function update(User $actor, User $target): bool
    {
        return $target->is_staff
            ? $this->manageStaff($actor)
            : $actor->is_staff && $actor->can(Permission::CustomersManage->value);
    }

    public function delete(User $actor, User $target): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
