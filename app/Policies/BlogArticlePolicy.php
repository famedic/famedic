<?php

namespace App\Policies;

use App\Enums\BlogArticleStatus;
use App\Models\BlogArticle;
use App\Models\User;
use App\Support\Blog\BlogAccess;

/**
 * Escritor: sólo artículos cuyo perfil de autor le pertenece (autoría determinada en servidor).
 * Administrador del blog (blog.manage.all): todos los artículos.
 */
class BlogArticlePolicy
{
    public function viewAny(User $user): bool
    {
        return BlogAccess::canAccess($user);
    }

    public function create(User $user): bool
    {
        return BlogAccess::canAccess($user);
    }

    public function view(User $user, BlogArticle $article): bool
    {
        return $this->owns($user, $article);
    }

    public function update(User $user, BlogArticle $article): bool
    {
        return $this->owns($user, $article);
    }

    public function preview(User $user, BlogArticle $article): bool
    {
        return $this->owns($user, $article);
    }

    public function publish(User $user, BlogArticle $article): bool
    {
        return $this->owns($user, $article);
    }

    public function unpublish(User $user, BlogArticle $article): bool
    {
        return $this->owns($user, $article);
    }

    public function delete(User $user, BlogArticle $article): bool
    {
        return $article->status === BlogArticleStatus::Draft
            && ! $article->hasBeenPublished()
            && $this->owns($user, $article);
    }

    public function assignAuthor(User $user): bool
    {
        return BlogAccess::canManageAll($user);
    }

    private function owns(User $user, BlogArticle $article): bool
    {
        if (BlogAccess::canManageAll($user)) {
            return true;
        }

        if (! BlogAccess::canAccess($user)) {
            return false;
        }

        $article->loadMissing('author');

        return (bool) $article->author?->isOwnedBy($user->administrator);
    }
}
