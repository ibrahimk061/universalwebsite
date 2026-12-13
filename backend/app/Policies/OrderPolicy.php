<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Orders and the phone block list: view needs orders.view, changes need orders.manage. */
class OrderPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->staff($actor) && $actor->can(Permission::OrdersView->value);
    }

    public function view(User $actor, Model $record): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->staff($actor) && $actor->can(Permission::OrdersManage->value);
    }

    public function update(User $actor, Model $record): bool
    {
        return $this->create($actor);
    }

    public function delete(User $actor, Model $record): bool
    {
        return $this->create($actor);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    private function staff(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active;
    }
}
