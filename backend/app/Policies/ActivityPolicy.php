<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Spatie\Activitylog\Models\Activity;

/** The audit log is read-only for everyone, including Owners. */
class ActivityPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_staff && $actor->can(Permission::ActivityLogView->value);
    }

    public function view(User $actor, Activity $activity): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, Activity $activity): bool
    {
        return false;
    }

    public function delete(User $actor, Activity $activity): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
