<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Brands, attributes and attribute sets: view with catalog.view,
 * change with catalog.manage. No bulk delete.
 */
class CatalogReferencePolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->staff($actor) && $actor->can(Permission::CatalogView->value);
    }

    public function view(User $actor, Model $record): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->manage($actor);
    }

    public function update(User $actor, Model $record): bool
    {
        return $this->manage($actor);
    }

    public function delete(User $actor, Model $record): bool
    {
        return $this->manage($actor);
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }

    private function manage(User $actor): bool
    {
        return $this->staff($actor) && $actor->can(Permission::CatalogManage->value);
    }

    private function staff(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active;
    }
}
