<?php

namespace App\Policies;

use App\Models\BlogAuthorProfile;
use App\Models\User;
use App\Support\Blog\BlogAccess;

class BlogAuthorProfilePolicy
{
    public function viewAny(User $user): bool
    {
        return BlogAccess::canManageAll($user);
    }

    public function create(User $user): bool
    {
        return BlogAccess::canManageAll($user);
    }

    public function update(User $user, BlogAuthorProfile $profile): bool
    {
        if (BlogAccess::canManageAll($user)) {
            return true;
        }

        return BlogAccess::canAccess($user) && $profile->isOwnedBy($user->administrator);
    }

    /** Activar/desactivar y vincular cuentas: sólo administración del blog. */
    public function manage(User $user, BlogAuthorProfile $profile): bool
    {
        return BlogAccess::canManageAll($user);
    }

    public function delete(User $user, BlogAuthorProfile $profile): bool
    {
        return BlogAccess::canManageAll($user);
    }
}
