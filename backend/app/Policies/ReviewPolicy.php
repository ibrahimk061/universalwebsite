<?php

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Reviews\Models\ProductReview;
use App\Models\User;

/** Review moderation: staff with reviews.manage. Nobody creates or edits reviews in admin. */
class ReviewPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active && $actor->can(Permission::ReviewsManage->value);
    }

    public function view(User $actor, ProductReview $review): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return false;
    }

    public function update(User $actor, ProductReview $review): bool
    {
        return $this->viewAny($actor); // approve / reject only, through ReviewService
    }

    public function delete(User $actor, ProductReview $review): bool
    {
        return false;
    }

    public function deleteAny(User $actor): bool
    {
        return false;
    }
}
