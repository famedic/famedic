<?php

namespace App\Services\Blog;

use App\Models\Administrator;
use App\Models\BlogAuthorProfile;

class BlogAuthorProfiles
{
    public function __construct(private readonly BlogSlugs $slugs) {}

    /**
     * Perfil público del administrador (se crea con su nombre si no existe).
     * No copia correo, teléfono ni otros datos privados de la cuenta.
     */
    public function forAdministrator(Administrator $administrator): BlogAuthorProfile
    {
        $existing = BlogAuthorProfile::query()->where('administrator_id', $administrator->id)->first();

        if ($existing) {
            return $existing;
        }

        $user = $administrator->user;
        $name = trim(implode(' ', array_filter([$user?->name, $user?->paternal_lastname]))) ?: 'Equipo Famedic';

        return BlogAuthorProfile::create([
            'administrator_id' => $administrator->id,
            'display_name' => $name,
            'slug' => $this->slugs->uniqueAuthorSlug($this->slugs->make($name)),
            'is_active' => true,
        ]);
    }
}
