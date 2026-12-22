<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Permisos del módulo Blog y rol "Escritor".
 *
 * - blog.manage             Acceso al blog: artículos propios y perfil público propio.
 * - blog.manage.categories  Crear y editar categorías compartidas.
 * - blog.manage.all         Gestionar todos los artículos, autores, perfiles y eliminar categorías.
 *
 * Idempotente (firstOrCreate). La columna "description" sólo existe en algunas
 * bases; se usa únicamente si está presente (mismo patrón que otras migraciones).
 */
return new class extends Migration
{
    public function up(): void
    {
        $hasDescription = Schema::hasColumn((new Permission)->getTable(), 'description');
        $attributes = fn (?int $parentId, string $description) => array_filter([
            'permission_id' => $parentId,
            'description' => $hasDescription ? $description : null,
        ], fn ($value) => $value !== null);

        $manage = Permission::firstOrCreate(
            ['name' => 'blog.manage', 'guard_name' => 'web'],
            $attributes(null, 'Acceder al blog: crear y publicar artículos propios y editar su perfil público'),
        );

        $categories = Permission::firstOrCreate(
            ['name' => 'blog.manage.categories', 'guard_name' => 'web'],
            $attributes($manage->id, 'Crear y editar categorías del blog'),
        );

        $all = Permission::firstOrCreate(
            ['name' => 'blog.manage.all', 'guard_name' => 'web'],
            $attributes($manage->id, 'Gestionar todos los artículos, autores y categorías del blog'),
        );

        $writer = Role::firstOrCreate(['name' => 'Escritor', 'guard_name' => 'web']);
        $writer->givePermissionTo([$manage, $categories]);

        $admin = Role::where('name', 'Administrador')->first();
        if ($admin) {
            $admin->givePermissionTo([$manage, $categories, $all]);
        }

        $this->forgetPermissionCache();
    }

    public function down(): void
    {
        Role::where('name', 'Escritor')->where('guard_name', 'web')->delete();

        Permission::whereIn('name', ['blog.manage.all', 'blog.manage.categories'])->delete();
        Permission::where('name', 'blog.manage')->delete();

        $this->forgetPermissionCache();
    }

    private function forgetPermissionCache(): void
    {
        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }
};
