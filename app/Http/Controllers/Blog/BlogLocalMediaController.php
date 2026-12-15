<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogMedia;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Entrega de imágenes locales de Educación en Salud (disco "public").
 * Sólo se sirven rutas registradas como medio local listo: nunca un archivo
 * arbitrario del disco. No depende de "php artisan storage:link".
 */
class BlogLocalMediaController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        $media = BlogMedia::query()
            ->where('delivery_type', BlogMedia::DELIVERY_LOCAL)
            ->where('status', BlogMedia::STATUS_READY)
            ->where('public_id', $path)
            ->first();

        $disk = Storage::disk(BlogMedia::LOCAL_DISK);

        abort_unless($media && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=604800',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
