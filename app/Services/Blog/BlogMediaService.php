<?php

namespace App\Services\Blog;

use App\Models\Administrator;
use App\Models\BlogAuthorProfile;
use App\Models\BlogHomeSetting;
use App\Models\BlogMedia;
use App\Models\NewsletterEmailTemplate;
use App\Services\Blog\Cloudinary\CloudinaryClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Ciclo de vida de los medios del blog en Cloudinary:
 *
 * 1. sign:    el servidor valida tipo/tamaño, registra la carga (pending) y firma
 *             parámetros para ESE public_id con entrega "authenticated" (privada).
 * 2. upload:  el navegador sube directo a Cloudinary (progreso en el editor).
 * 3. confirm: el servidor verifica la firma de la respuesta, consulta el recurso
 *             en la Admin API (formato y bytes autoritativos) y lo marca ready.
 * 4. visibilidad: un medio pasa a "upload" (público) sólo cuando lo referencia un
 *             artículo visible o un perfil activo; vuelve a "authenticated" al retirarse.
 * 5. limpieza: blog:prune-media elimina cargas no confirmadas y medios sin
 *             referencias tras un periodo de gracia; nunca un medio en uso.
 */
class BlogMediaService
{
    private const VARIANTS = [
        'content' => 'c_limit,w_1600/f_auto,q_auto',
        'card' => 'c_fill,g_auto,w_800,h_450/f_auto,q_auto',
        'og' => 'c_fill,g_auto,w_1200,h_630/q_auto',
        'avatar' => 'c_fill,g_face,w_256,h_256/f_auto,q_auto',
        'thumb' => 'c_fill,g_auto,w_320,h_180/f_auto,q_auto',
    ];

    public function __construct(private readonly CloudinaryClient $cloudinary) {}

    public function isEnabled(): bool
    {
        return $this->cloudinary->isConfigured();
    }

    public function kinds(): array
    {
        return config('blog.media', []);
    }

    public function editorConfig(): array
    {
        return [
            // Sin Cloudinary (p. ej. desarrollo local) las imágenes se guardan en el disco "public".
            'enabled' => $this->isEnabled() || $this->localUploadsEnabled(),
            'mode' => $this->isEnabled() ? 'cloudinary' : 'local',
            'local_kinds' => ['image'],
            'kinds' => collect($this->kinds())->map(fn (array $config) => [
                'label' => $config['label'],
                'max_bytes' => $config['max_bytes'],
                'mimes' => $config['mimes'],
                'formats' => $config['formats'],
            ])->all(),
        ];
    }

    /**
     * @return array{media: array, upload: array}
     */
    public function createUploadTicket(Administrator $administrator, string $kind, string $filename, int $bytes, ?string $mime): array
    {
        $config = $this->kinds()[$kind] ?? null;

        if (! $config) {
            throw ValidationException::withMessages(['kind' => 'Tipo de medio no admitido.']);
        }

        if (! $this->isEnabled()) {
            throw ValidationException::withMessages(['file' => 'La carga de medios no está disponible: falta configurar Cloudinary en el servidor.']);
        }

        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if ($extension === '' || ! in_array($extension, $config['formats'], true)) {
            throw ValidationException::withMessages(['file' => 'Formato no admitido. Formatos permitidos: '.implode(', ', $config['formats']).'.']);
        }

        if ($mime !== null && $mime !== '' && ! in_array(strtolower($mime), $config['mimes'], true)) {
            throw ValidationException::withMessages(['file' => 'Tipo de archivo no admitido para '.$config['label'].'.']);
        }

        if ($bytes <= 0 || $bytes > $config['max_bytes']) {
            throw ValidationException::withMessages(['file' => 'El archivo supera el tamaño máximo de '.$this->humanBytes($config['max_bytes']).'.']);
        }

        $publicId = implode('/', array_filter([
            $this->cloudinary->folder(),
            app()->environment(),
            now()->format('Y/m'),
            (string) Str::uuid(),
        ]));

        $media = BlogMedia::create([
            'public_id' => $publicId,
            'kind' => $kind,
            'resource_type' => $config['resource_type'],
            'delivery_type' => BlogMedia::DELIVERY_AUTHENTICATED,
            'status' => BlogMedia::STATUS_PENDING,
            'mime' => $mime ? strtolower($mime) : null,
            'original_filename' => Str::limit(basename($filename), 250, ''),
            'uploaded_by_administrator_id' => $administrator->id,
        ]);

        return [
            'media' => ['id' => $media->id, 'kind' => $media->kind],
            'upload' => $this->cloudinary->signedUploadParameters($publicId, $config['resource_type'], $config['formats']),
        ];
    }

    public function confirm(BlogMedia $media, array $payload): BlogMedia
    {
        if ($media->isReady()) {
            return $media;
        }

        $config = $this->kinds()[$media->kind] ?? null;
        $publicId = (string) ($payload['public_id'] ?? '');
        $version = $payload['version'] ?? null;
        $signature = (string) ($payload['signature'] ?? '');

        if (! $config || $publicId !== $media->public_id || ! is_numeric($version) || $signature === '') {
            throw ValidationException::withMessages(['file' => 'La respuesta de carga no corresponde a la carga autorizada.']);
        }

        if (! $this->cloudinary->verifyUploadSignature($publicId, (string) $version, $signature)) {
            throw ValidationException::withMessages(['file' => 'No se pudo verificar la firma de la carga.']);
        }

        $resource = $this->cloudinary->resource($media->resource_type, BlogMedia::DELIVERY_AUTHENTICATED, $media->public_id);

        if (! $resource) {
            throw ValidationException::withMessages(['file' => 'El archivo no se encontró en Cloudinary.']);
        }

        $format = strtolower((string) ($resource['format'] ?? ''));
        $bytes = (int) ($resource['bytes'] ?? 0);

        if (! in_array($format, $config['formats'], true) || $bytes <= 0 || $bytes > $config['max_bytes']) {
            $this->safeDestroy($media);
            $media->delete();

            throw ValidationException::withMessages(['file' => 'El archivo no cumple con el formato o tamaño permitido y fue descartado.']);
        }

        $media->forceFill([
            'status' => BlogMedia::STATUS_READY,
            'format' => $format,
            'bytes' => $bytes,
            'width' => isset($resource['width']) ? (int) $resource['width'] : null,
            'height' => isset($resource['height']) ? (int) $resource['height'] : null,
            'duration' => isset($resource['duration']) ? (float) $resource['duration'] : null,
            'version' => (int) ($resource['version'] ?? $version),
            'confirmed_at' => now(),
            'unreferenced_since' => now(),
        ])->save();

        return $media;
    }

    /**
     * Recalcula referencias y visibilidad de los medios indicados.
     *
     * @param  iterable<int>  $mediaIds
     */
    public function syncMedia(iterable $mediaIds): void
    {
        $ids = collect($mediaIds)->filter()->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            return;
        }

        BlogMedia::query()->whereIn('id', $ids)->ready()->get()->each(function (BlogMedia $media) {
            $referenced = $media->isReferenced();

            if ($referenced && $media->unreferenced_since !== null) {
                $media->forceFill(['unreferenced_since' => null])->save();
            } elseif (! $referenced && $media->unreferenced_since === null) {
                $media->forceFill(['unreferenced_since' => now()])->save();
            }

            $this->syncVisibility($media);
        });
    }

    public function shouldBePublic(BlogMedia $media): bool
    {
        return $media->articles()->publiclyVisible()->exists()
            || BlogHomeSetting::query()->where('hero_media_id', $media->id)->exists()
            || BlogAuthorProfile::query()->active()->where('photo_media_id', $media->id)->exists()
            || NewsletterEmailTemplate::query()->where('banner_media_id', $media->id)->exists()
            || NewsletterEmailTemplate::query()->where('content_media_id', $media->id)->exists();
    }

    public function syncVisibility(BlogMedia $media): void
    {
        if ($media->isLocal()) {
            return;
        }

        if (! $this->isEnabled() || ! $media->isReady()) {
            return;
        }

        $target = $this->shouldBePublic($media) ? BlogMedia::DELIVERY_PUBLIC : BlogMedia::DELIVERY_AUTHENTICATED;

        if ($media->delivery_type === $target) {
            return;
        }

        try {
            $result = $this->cloudinary->changeDeliveryType($media->resource_type, $media->public_id, $media->delivery_type, $target);

            $media->forceFill([
                'delivery_type' => $target,
                'version' => isset($result['version']) ? (int) $result['version'] : $media->version,
            ])->save();
        } catch (Throwable $exception) {
            // Si falla, el medio se sigue sirviendo con URL firmada para el
            // artículo visible y queda privado para todo lo demás.
            Log::warning('blog.media.visibility_sync_failed', [
                'media_id' => $media->id,
                'target' => $target,
                'error' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * URL de entrega según la visibilidad efectiva. Con $allowPrivate=false nunca
     * se emite una URL firmada (un borrador no se revela aunque se conozca el id).
     */
    public function url(?BlogMedia $media, string $variant = 'content', bool $allowPrivate = false): ?string
    {
        if ($media && $media->isLocal()) {
            return $media->isReady() ? $this->localUrl($media) : null;
        }

        if (! $media || ! $media->isReady() || ! $this->isEnabled()) {
            return null;
        }

        if (! $media->isPublic() && ! $allowPrivate) {
            return null;
        }

        $transformation = $media->kind === 'image' ? (self::VARIANTS[$variant] ?? self::VARIANTS['content']) : null;
        $format = $media->format;

        if ($media->kind === 'image' && $variant === 'og') {
            $format = 'jpg';
        }

        return $this->cloudinary->deliveryUrl(
            $media->resource_type,
            $media->delivery_type,
            $media->public_id,
            $format,
            $media->version,
            $transformation,
        );
    }

    public function posterUrl(?BlogMedia $media, bool $allowPrivate = false): ?string
    {
        if (! $media || $media->kind !== 'video' || $media->isLocal() || ! $media->isReady() || ! $this->isEnabled()) {
            return null;
        }

        if (! $media->isPublic() && ! $allowPrivate) {
            return null;
        }

        return $this->cloudinary->deliveryUrl('video', $media->delivery_type, $media->public_id, 'jpg', $media->version, 'so_0,c_limit,w_1280');
    }

    public function present(?BlogMedia $media, string $variant = 'content', bool $allowPrivate = false): ?array
    {
        $url = $this->url($media, $variant, $allowPrivate);

        if (! $url) {
            return null;
        }

        return [
            'id' => $media->id,
            'kind' => $media->kind,
            'url' => $url,
            'poster_url' => $this->posterUrl($media, $allowPrivate),
            'width' => $media->width,
            'height' => $media->height,
            'format' => $media->format,
            'mime' => $this->mimeFor($media),
            'duration' => $media->duration,
        ];
    }

    /**
     * Datos para el editor (siempre con URL firmada: sólo usuarios autorizados lo ven).
     */
    public function presentForEditor(?BlogMedia $media): ?array
    {
        if (! $media) {
            return null;
        }

        return [
            'id' => $media->id,
            'kind' => $media->kind,
            'status' => $media->status,
            'original_filename' => $media->original_filename,
            'url' => $this->url($media, $media->kind === 'image' ? 'thumb' : 'content', true),
            'poster_url' => $this->posterUrl($media, true),
            'format' => $media->format,
            'bytes' => $media->bytes,
        ];
    }

    public function mimeFor(BlogMedia $media): ?string
    {
        return match ([$media->kind, $media->format]) {
            ['video', 'mp4'] => 'video/mp4',
            ['video', 'webm'] => 'video/webm',
            ['video', 'mov'] => 'video/quicktime',
            ['audio', 'mp3'] => 'audio/mpeg',
            ['audio', 'm4a'], ['audio', 'mp4'], ['audio', 'aac'] => 'audio/mp4',
            ['audio', 'wav'] => 'audio/wav',
            ['audio', 'ogg'] => 'audio/ogg',
            ['audio', 'webm'] => 'audio/webm',
            default => $media->mime,
        };
    }

    /**
     * Elimina cargas abandonadas y medios sin referencias tras el periodo de gracia.
     *
     * @return array{pending:int, unreferenced:int, skipped:int}
     */
    public function prune(bool $dryRun = false): array
    {
        $stats = ['pending' => 0, 'unreferenced' => 0, 'skipped' => 0];
        $pendingCutoff = now()->subHours((int) config('blog.media_prune.pending_hours', 24));
        $unreferencedCutoff = now()->subDays((int) config('blog.media_prune.unreferenced_days', 7));

        $candidates = BlogMedia::query()
            ->where(function ($query) use ($pendingCutoff, $unreferencedCutoff) {
                $query->where(fn ($q) => $q->where('status', BlogMedia::STATUS_PENDING)->where('created_at', '<', $pendingCutoff))
                    ->orWhere(fn ($q) => $q->where('status', BlogMedia::STATUS_READY)->whereNotNull('unreferenced_since')->where('unreferenced_since', '<', $unreferencedCutoff));
            })
            ->orderBy('id')
            ->limit(500)
            ->get();

        foreach ($candidates as $media) {
            $deleted = DB::transaction(function () use ($media, $dryRun) {
                $fresh = BlogMedia::query()->lockForUpdate()->find($media->id);

                if (! $fresh || $fresh->isReferenced()) {
                    if ($fresh && $fresh->unreferenced_since) {
                        $fresh->forceFill(['unreferenced_since' => null])->save();
                    }

                    return false;
                }

                if ($dryRun) {
                    return true;
                }

                if ($fresh->isLocal()) {
                    Storage::disk(BlogMedia::LOCAL_DISK)->delete($fresh->public_id);
                    $fresh->delete();

                    return true;
                }

                if (! $this->isEnabled()) {
                    // Sin credenciales no se puede borrar el archivo remoto: sólo se
                    // limpian registros de cargas que nunca se confirmaron.
                    if ($fresh->status !== BlogMedia::STATUS_PENDING) {
                        return false;
                    }
                } elseif (! $this->safeDestroy($fresh)) {
                    return false;
                }

                $fresh->delete();

                return true;
            });

            if (! $deleted) {
                $stats['skipped']++;
            } elseif ($media->status === BlogMedia::STATUS_PENDING) {
                $stats['pending']++;
            } else {
                $stats['unreferenced']++;
            }
        }

        return $stats;
    }

    public function localUploadsEnabled(): bool
    {
        return (bool) config('blog.local_uploads', true);
    }

    public function localUrl(BlogMedia $media): string
    {
        return route('blog.media.local', ['path' => $media->public_id]);
    }

    /**
     * Carga directa al servidor (disco "public") cuando Cloudinary no está
     * configurado. Sólo imágenes; el medio queda listo de inmediato.
     */
    public function storeLocalUpload(Administrator $administrator, UploadedFile $file, string $kind = 'image'): BlogMedia
    {
        $config = $this->kinds()[$kind] ?? null;

        if ($kind !== 'image' || ! $config) {
            throw ValidationException::withMessages(['file' => 'Sin Cloudinary sólo se pueden subir imágenes.']);
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());

        if (! in_array($extension, $config['formats'], true) || ! in_array(strtolower((string) $file->getMimeType()), $config['mimes'], true)) {
            throw ValidationException::withMessages(['file' => 'Formato no admitido. Formatos permitidos: '.implode(', ', $config['formats']).'.']);
        }

        if ($file->getSize() <= 0 || $file->getSize() > $config['max_bytes']) {
            throw ValidationException::withMessages(['file' => 'El archivo supera el tamaño máximo de '.$this->humanBytes($config['max_bytes']).'.']);
        }

        $path = $file->storeAs('blog/uploads/'.now()->format('Y/m'), Str::uuid().'.'.$extension, BlogMedia::LOCAL_DISK);
        $size = @getimagesize($file->getRealPath()) ?: [null, null];

        return BlogMedia::create([
            'public_id' => $path,
            'kind' => 'image',
            'resource_type' => 'image',
            'delivery_type' => BlogMedia::DELIVERY_LOCAL,
            'status' => BlogMedia::STATUS_READY,
            'format' => $extension === 'jpeg' ? 'jpg' : $extension,
            'mime' => strtolower((string) $file->getMimeType()),
            'bytes' => $file->getSize(),
            'width' => $size[0] ?? null,
            'height' => $size[1] ?? null,
            'original_filename' => Str::limit($file->getClientOriginalName(), 250, ''),
            'uploaded_by_administrator_id' => $administrator->id,
            'confirmed_at' => now(),
            'unreferenced_since' => now(),
        ]);
    }

    private function safeDestroy(BlogMedia $media): bool
    {
        try {
            return $this->cloudinary->destroy($media->resource_type, $media->delivery_type, $media->public_id);
        } catch (Throwable $exception) {
            Log::warning('blog.media.destroy_failed', ['media_id' => $media->id, 'error' => $exception->getMessage()]);

            return false;
        }
    }

    private function humanBytes(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576).' MB' : round($bytes / 1024).' KB';
    }

    /**
     * @param  Collection<int, BlogMedia>|array  $ids
     * @return Collection<int, BlogMedia>
     */
    public function loadMany(iterable $ids): Collection
    {
        $ids = collect($ids)->filter()->map(fn ($id) => (int) $id)->unique()->values();

        return $ids->isEmpty()
            ? collect()
            : BlogMedia::query()->whereIn('id', $ids)->get()->keyBy('id');
    }
}
