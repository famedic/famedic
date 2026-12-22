<?php

namespace App\Policies;

use App\Models\BlogMedia;
use App\Models\User;
use App\Support\Blog\BlogAccess;

class BlogMediaPolicy
{
    public function create(User $user): bool
    {
        return BlogAccess::canAccess($user);
    }

    /** Confirmar o usar una carga: quien la subió o la administración del blog. */
    public function use(User $user, BlogMedia $media): bool
    {
        if (BlogAccess::canManageAll($user)) {
            return true;
        }

        return BlogAccess::canAccess($user)
            && $media->uploaded_by_administrator_id !== null
            && (int) $media->uploaded_by_administrator_id === (int) $user->administrator?->id;
    }
}
