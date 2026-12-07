<?php

namespace App\Support\Blog;

use App\Models\Administrator;
use App\Models\User;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Permisos del blog sobre el modelo de roles/permisos existente (Spatie + Administrator).
 */
final class BlogAccess
{
    public const ACCESS = 'blog.manage';

    public const CATEGORIES = 'blog.manage.categories';

    public const ALL = 'blog.manage.all';

    public const WRITER_ROLE = 'Escritor';

    public static function administrator(?User $user): ?Administrator
    {
        return $user?->administrator;
    }

    public static function has(?Administrator $administrator, string $permission): bool
    {
        if (! $administrator) {
            return false;
        }

        try {
            return $administrator->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    public static function canAccess(?User $user): bool
    {
        $administrator = self::administrator($user);

        return self::has($administrator, self::ACCESS) || self::has($administrator, self::ALL);
    }

    public static function canManageAll(?User $user): bool
    {
        return self::has(self::administrator($user), self::ALL);
    }

    public static function canManageCategories(?User $user): bool
    {
        $administrator = self::administrator($user);

        return self::has($administrator, self::CATEGORIES) || self::has($administrator, self::ALL);
    }

    /**
     * Un administrador cuyos permisos son exclusivamente del blog (p. ej. sólo
     * el rol Escritor) sólo puede entrar a /admin/blog. Así obtiene acceso al
     * blog sin heredar el acceso implícito a pantallas del admin que hoy no
     * exigen un permiso específico (resumen, workspace, etc.).
     */
    public static function isBlogOnlyAdministrator(?Administrator $administrator): bool
    {
        if (! $administrator) {
            return false;
        }

        $permissions = $administrator->getAllPermissions()->pluck('name');

        if ($permissions->isEmpty()) {
            return false;
        }

        return $permissions->every(fn (string $name) => str_starts_with($name, 'blog.'));
    }
}
