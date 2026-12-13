<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Delivery zones, options and shipping classes: shipping.manage only
 * (Owner, Manager). Writes go through ShippingService, which checks again.
 */
class ShippingPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can(Permission::ShippingManage->value);
    }

    public function view(User $actor, Model $record): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, Model $record): bool
    {
        return $this->viewAny($actor);
    }

    public function delete(User $actor, Model $record): bool
    {
        return $this->viewAny($actor);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
