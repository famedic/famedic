<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogMedia;
use App\Services\Blog\BlogMediaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Carga firmada y autenticada a Cloudinary. El navegador sube directo al
 * proveedor con una firma de alcance limitado (un public_id, entrega privada,
 * formatos permitidos) generada aquí; los secretos nunca salen del servidor.
 */
class BlogMediaController extends Controller
{
    public function __construct(private readonly BlogMediaService $media) {}

    public function sign(Request $request): JsonResponse
    {
        $this->authorize('create', BlogMedia::class);

        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', array_keys(config('blog.media', [])))],
            'filename' => ['required', 'string', 'max:255'],
            'bytes' => ['required', 'integer', 'min:1'],
            'mime' => ['nullable', 'string', 'max:100'],
        ]);

        $ticket = $this->media->createUploadTicket(
            $request->user()->administrator,
            $data['kind'],
            $data['filename'],
            (int) $data['bytes'],
            $data['mime'] ?? null,
        );

        return response()->json($ticket, 201);
    }

    /**
     * Carga local (sin Cloudinary): el archivo llega al servidor y se guarda
     * en el disco "public". Sólo imágenes.
     */
    public function upload(Request $request): JsonResponse
    {
        $this->authorize('create', BlogMedia::class);

        abort_if($this->media->isEnabled() || ! $this->media->localUploadsEnabled(), 404);

        $request->validate([
            'kind' => ['nullable', 'string', 'in:image'],
            'file' => ['required', 'file', 'image', 'max:'.(int) ceil(((int) config('blog.media.image.max_bytes')) / 1024)],
        ], [
            'file.image' => 'El archivo debe ser una imagen (JPG, PNG, WEBP o GIF).',
            'file.max' => 'La imagen supera el tamaño máximo permitido.',
        ]);

        $media = $this->media->storeLocalUpload($request->user()->administrator, $request->file('file'));

        return response()->json(['media' => $this->media->presentForEditor($media)], 201);
    }

    public function confirm(Request $request, BlogMedia $media): JsonResponse
    {
        $this->authorize('use', $media);

        $data = $request->validate([
            'public_id' => ['required', 'string', 'max:255'],
            'version' => ['required'],
            'signature' => ['required', 'string', 'max:100'],
        ]);

        try {
            $media = $this->media->confirm($media, $data);
        } catch (RuntimeException $exception) {
            Log::warning('blog.media.confirm_failed', ['media_id' => $media->id, 'error' => $exception->getMessage()]);

            return response()->json([
                'message' => 'No se pudo verificar la carga con Cloudinary. Intenta de nuevo.',
                'errors' => ['file' => ['No se pudo verificar la carga con Cloudinary. Intenta de nuevo.']],
            ], 502);
        }

        return response()->json(['media' => $this->media->presentForEditor($media)]);
    }
}
