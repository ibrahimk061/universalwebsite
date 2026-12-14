<?php

namespace App\Policies;

use App\Domain\Content\Models\Page;
use App\Domain\Identity\Enums\Permission;
use App\Models\User;

/** Content pages (policies, about …): staff with content.manage. */
class PagePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can(Permission::ContentManage->value);
    }

    public function view(User $actor, Page $page): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, Page $page): bool
    {
        return $this->viewAny($actor);
    }

    public function delete(User $actor, Page $page): bool
    {
        return $this->viewAny($actor);
    }

    public function deleteAny(User $actor): bool
    {
        return false; // one at a time, through PageService
    }
}
