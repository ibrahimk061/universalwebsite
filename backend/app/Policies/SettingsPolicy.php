<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/** Store-wide money settings (VAT rates): Owner only (settings.manage). */
class SettingsPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can(Permission::SettingsManage->value);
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
