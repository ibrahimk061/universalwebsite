<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Media library and folders: catalog or content staff may view and upload.
 * Deleting goes through MediaService (refused while an image is in use).
 */
class MediaPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->staff($actor) && ($actor->can(Permission::CatalogView->value) || $actor->can(Permission::ContentManage->value));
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

    public function manage(User $actor): bool
    {
        return $this->staff($actor) && ($actor->can(Permission::CatalogManage->value) || $actor->can(Permission::ContentManage->value));
    }

    private function staff(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active;
    }
}
