<?php

namespace App\Policies;

use App\Domain\Catalog\Models\Category;
use App\Domain\Identity\Enums\Permission;
use App\Models\User;

/**
 * Structure (name, URL, parent, image, delete) needs catalog.manage.
 * SEO copy, FAQs and SEO metadata may also be edited with content.manage.
 */
class CategoryPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->staff($actor)
            && ($actor->can(Permission::CatalogView->value) || $actor->can(Permission::ContentManage->value));
    }

    public function view(User $actor, Category $category): bool
    {
        return $this->viewAny($actor);
    }

    public function create(User $actor): bool
    {
        return $this->manageStructure($actor);
    }

    public function update(User $actor, Category $category): bool
    {
        return $this->manageStructure($actor) || $this->manageContent($actor);
    }

    public function delete(User $actor, Category $category): bool
    {
        return $this->manageStructure($actor);
    }

    public function deleteAny(User $actor): bool
    {
        return false; // one at a time, through CategoryService
    }

    public function manageStructure(User $actor): bool
    {
        return $this->staff($actor) && $actor->can(Permission::CatalogManage->value);
    }

    public function manageContent(User $actor): bool
    {
        return $this->staff($actor)
            && ($actor->can(Permission::CatalogManage->value) || $actor->can(Permission::ContentManage->value));
    }

    private function staff(User $actor): bool
    {
        return $actor->is_staff && $actor->is_active;
    }
}
