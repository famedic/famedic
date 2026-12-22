<?php

namespace App\Policies;

use App\Models\BlogCategory;
use App\Models\User;
use App\Support\Blog\BlogAccess;

class BlogCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return BlogAccess::canAccess($user);
    }

    public function create(User $user): bool
    {
        return BlogAccess::canManageCategories($user);
    }

    public function update(User $user, BlogCategory $category): bool
    {
        return BlogAccess::canManageCategories($user);
    }

    public function delete(User $user, BlogCategory $category): bool
    {
        return BlogAccess::canManageAll($user);
    }
}
