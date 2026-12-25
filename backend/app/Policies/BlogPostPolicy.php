<?php

namespace App\Policies;

use App\Domain\Content\Models\BlogPost;
use App\Domain\Identity\Enums\Permission;
use App\Models\User;

/** Blog posts: staff with content.manage. */
class BlogPostPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can(Permission::ContentManage->value);
    }

    public function view(User $actor, BlogPost $post): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->viewAny($actor);
    }

    public function update(User $actor, BlogPost $post): bool
    {
        return $this->viewAny($actor);
    }

    public function delete(User $actor, BlogPost $post): bool
    {
        return $this->viewAny($actor);
    }

    public function deleteAny(User $actor): bool
    {
        return false; // one at a time, through BlogPostService
    }
}
