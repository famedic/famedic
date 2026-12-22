<?php

/*
|--------------------------------------------------------------------------
| Blog de Famedic
|--------------------------------------------------------------------------
|
| Configuración del módulo de Blog (área pública /blog y administración en
| /admin/blog). Los secretos de Cloudinary sólo viven en variables de entorno
| del servidor; nunca se envían al navegador. Ver docs/blog/README.md.
|
*/

return [

    'per_page' => (int) (env('BLOG_PER_PAGE') ?: 9),

    'related_limit' => 3,

    // Sin Cloudinary, permite subir imágenes al disco "public" del servidor
    // (se sirven por /educacion-en-salud/media/...). Útil en desarrollo.
    'local_uploads' => filter_var(env('BLOG_LOCAL_UPLOADS', true), FILTER_VALIDATE_BOOL),

    // Muestra iframes de Instagram/Facebook/TikTok (previa interacción). Si se
    // desactiva o el proveedor bloquea el embed, se muestra una tarjeta con enlace.
    'social_embeds_enabled' => filter_var(env('BLOG_SOCIAL_EMBEDS_ENABLED', true), FILTER_VALIDATE_BOOL),

    // Credenciales: CLOUDINARY_CLOUD_NAME / CLOUDINARY_API_KEY / CLOUDINARY_API_SECRET
    // (o CLOUDINARY_URL). Acepta alias como CLOUDINARY_PROJECT como respaldo.
    'cloudinary' => [
        ...\App\Support\Blog\CloudinaryEnv::resolve(),
        // Carpeta/namespace exclusivo del blog dentro de la cuenta de Cloudinary.
        'folder' => trim((string) (env('BLOG_CLOUDINARY_FOLDER') ?: 'famedic/blog'), '/'),
        'api_base_url' => rtrim((string) env('CLOUDINARY_API_BASE_URL', 'https://api.cloudinary.com/v1_1'), '/'),
        'delivery_base_url' => rtrim((string) env('CLOUDINARY_DELIVERY_BASE_URL', 'https://res.cloudinary.com'), '/'),
        'timeout' => (int) env('CLOUDINARY_TIMEOUT', 20),
    ],

    /*
     * Tipos y límites por medio. "formats" se valida contra el formato que
     * reporta Cloudinary tras la carga (fuente autoritativa); "mimes" se usa
     * para validar la solicitud de firma y para el atributo accept del editor.
     */
    'media' => [
        'image' => [
            'label' => 'Imagen',
            'resource_type' => 'image',
            'max_bytes' => (int) (env('BLOG_MEDIA_IMAGE_MAX_BYTES') ?: 10 * 1024 * 1024),
            'mimes' => ['image/jpeg', 'image/png', 'image/webp', 'image/gif'],
            'formats' => ['jpg', 'jpeg', 'png', 'webp', 'gif'],
        ],
        'video' => [
            'label' => 'Video',
            'resource_type' => 'video',
            'max_bytes' => (int) (env('BLOG_MEDIA_VIDEO_MAX_BYTES') ?: 200 * 1024 * 1024),
            'mimes' => ['video/mp4', 'video/webm', 'video/quicktime'],
            'formats' => ['mp4', 'webm', 'mov'],
        ],
        'audio' => [
            'label' => 'Audio',
            // Cloudinary gestiona audio como resource_type "video".
            'resource_type' => 'video',
            'max_bytes' => (int) (env('BLOG_MEDIA_AUDIO_MAX_BYTES') ?: 50 * 1024 * 1024),
            'mimes' => ['audio/mpeg', 'audio/mp3', 'audio/mp4', 'audio/x-m4a', 'audio/aac', 'audio/wav', 'audio/x-wav', 'audio/ogg', 'audio/webm'],
            'formats' => ['mp3', 'm4a', 'aac', 'wav', 'ogg', 'webm', 'mp4'],
        ],
    ],

    'media_prune' => [
        // Cargas firmadas que nunca se confirmaron.
        'pending_hours' => (int) (env('BLOG_MEDIA_PRUNE_PENDING_HOURS') ?: 24),
        // Medios confirmados sin ninguna referencia durante este periodo.
        'unreferenced_days' => (int) (env('BLOG_MEDIA_PRUNE_UNREFERENCED_DAYS') ?: 7),
    ],

];
