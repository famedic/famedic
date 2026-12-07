<?php

use App\Enums\BlogArticleStatus;
use App\Models\Administrator;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogMedia;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

if (! function_exists('blogAdministratorUser')) {
    /**
     * Crea un usuario administrador con los permisos/roles indicados.
     */
    function blogAdministratorUser(array $permissions = [], array $roles = [], bool $actingAs = true): User
    {
        $user = User::factory()->create();
        $administrator = Administrator::factory()->for($user)->create();

        foreach ($permissions as $permission) {
            $administrator->givePermissionTo(Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']));
        }

        foreach ($roles as $role) {
            $administrator->assignRole($role);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user = $user->fresh('administrator');

        if ($actingAs) {
            test()->actingAs($user);
        }

        return $user;
    }

    /** Escritor: sólo el rol "Escritor" (creado por la migración del blog). */
    function blogWriter(bool $actingAs = true): User
    {
        return blogAdministratorUser([], ['Escritor'], $actingAs);
    }

    /** Administrador del blog con acceso además a otros módulos. */
    function blogAdmin(bool $actingAs = true): User
    {
        return blogAdministratorUser(['blog.manage', 'blog.manage.categories', 'blog.manage.all', 'administrators.manage'], [], $actingAs);
    }

    function blogProfileFor(User $user): BlogAuthorProfile
    {
        return BlogAuthorProfile::factory()->forAdministrator($user->administrator)->create([
            'display_name' => 'Dra. Ana Ruiz',
        ]);
    }

    function blogPublishedArticle(array $attributes = [], ?BlogAuthorProfile $author = null, ?BlogCategory $category = null): BlogArticle
    {
        return BlogArticle::factory()->published()->create([
            'blog_author_profile_id' => ($author ?? BlogAuthorProfile::factory()->create())->id,
            'blog_category_id' => ($category ?? BlogCategory::factory()->create())->id,
            ...$attributes,
        ]);
    }

    function blogArticlePayload(array $overrides = []): array
    {
        return array_replace([
            'title' => 'Cómo prepararte para tu química sanguínea',
            'slug' => '',
            'excerpt' => 'Todo lo que necesitas saber antes de tu estudio.',
            'cover_media_id' => null,
            'cover_alt' => '',
            'blog_category_id' => null,
            'seo_title' => '',
            'seo_description' => '',
            'blocks' => [
                ['id' => 'h1', 'type' => 'heading', 'data' => ['text' => 'Antes del estudio', 'level' => 2]],
                ['id' => 'p1', 'type' => 'paragraph', 'data' => ['text' => 'Mantén un ayuno de **8 horas**.']],
            ],
            'action' => 'save',
        ], $overrides);
    }

    /**
     * Doble de prueba de Cloudinary: credenciales ficticias + Http::fake.
     * Nunca se contacta al proveedor real.
     */
    function blogFakeCloudinary(array $resource = []): void
    {
        config([
            'blog.cloudinary.cloud_name' => 'test-cloud',
            'blog.cloudinary.api_key' => 'test-key',
            'blog.cloudinary.api_secret' => 'test-secret',
            'blog.cloudinary.folder' => 'famedic/blog',
            'blog.cloudinary.api_base_url' => 'https://api.cloudinary.test/v1_1',
            'blog.cloudinary.delivery_base_url' => 'https://res.cloudinary.test',
        ]);

        Http::fake([
            'api.cloudinary.test/v1_1/test-cloud/resources/*' => Http::response(array_replace([
                'format' => 'jpg',
                'bytes' => 204800,
                'width' => 1600,
                'height' => 900,
                'version' => 1733600000,
            ], $resource)),
            'api.cloudinary.test/v1_1/test-cloud/*/rename' => Http::response(['version' => 1733600100]),
            'api.cloudinary.test/v1_1/test-cloud/*/destroy' => Http::response(['result' => 'ok']),
        ]);
    }

    function blogReadyMedia(User $uploader, string $kind = 'image', array $attributes = []): BlogMedia
    {
        return BlogMedia::create([
            'public_id' => 'famedic/blog/testing/2026/12/'.Str::uuid(),
            'kind' => $kind,
            'resource_type' => $kind === 'image' ? 'image' : 'video',
            'delivery_type' => BlogMedia::DELIVERY_AUTHENTICATED,
            'status' => BlogMedia::STATUS_READY,
            'format' => $kind === 'image' ? 'jpg' : ($kind === 'video' ? 'mp4' : 'mp3'),
            'bytes' => 1024,
            'width' => $kind === 'image' ? 1600 : null,
            'height' => $kind === 'image' ? 900 : null,
            'version' => 1733600000,
            'uploaded_by_administrator_id' => $uploader->administrator->id,
            'confirmed_at' => now(),
            'unreferenced_since' => now(),
            ...$attributes,
        ]);
    }

    function blogDraftStatus(): string
    {
        return BlogArticleStatus::Draft->value;
    }
}
