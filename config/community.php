<?php

/*
|--------------------------------------------------------------------------
| Módulo de Comunidad de Famedic
|--------------------------------------------------------------------------
|
| Configuración para eventos, videos (Cloudinary / YouTube / Vimeo) y
| publicaciones de redes sociales en /comunidad y /admin/comunidad.
| Reutiliza las credenciales de Cloudinary del servidor; los secretos nunca
| se envían al navegador.
|
*/

return [

    'timezone' => env('COMMUNITY_TIMEZONE', 'America/Mexico_City'),

    'per_page' => (int) (env('COMMUNITY_PER_PAGE') ?: 9),

    // Sin Cloudinary, permite subir imágenes al disco "public" (storage/community).
    'local_uploads' => filter_var(env('COMMUNITY_LOCAL_UPLOADS', true), FILTER_VALIDATE_BOOL),

    'social_embeds_enabled' => filter_var(env('COMMUNITY_SOCIAL_EMBEDS_ENABLED', true), FILTER_VALIDATE_BOOL),

    'cloudinary' => [
        ...\App\Support\Blog\CloudinaryEnv::resolve(),
        'folder' => trim((string) (env('COMMUNITY_CLOUDINARY_FOLDER') ?: 'famedic/community'), '/'),
        'api_base_url' => rtrim((string) env('CLOUDINARY_API_BASE_URL', 'https://api.cloudinary.com/v1_1'), '/'),
        'delivery_base_url' => rtrim((string) env('CLOUDINARY_DELIVERY_BASE_URL', 'https://res.cloudinary.com'), '/'),
        'timeout' => (int) env('CLOUDINARY_TIMEOUT', 20),
    ],

    'media' => [
        'image' => [
            'label' => 'Imagen',
            'resource_type' => 'image',
            'max_bytes' => (int) (env('COMMUNITY_MEDIA_IMAGE_MAX_BYTES') ?: 10 * 1024 * 1024),
            'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            'formats' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        ],
        'video' => [
            'label' => 'Video',
            'resource_type' => 'video',
            'max_bytes' => (int) (env('COMMUNITY_MEDIA_VIDEO_MAX_BYTES') ?: 200 * 1024 * 1024),
            'mimes' => ['video/mp4', 'video/webm', 'video/quicktime'],
            'formats' => ['mp4', 'webm', 'mov'],
        ],
    ],

];
