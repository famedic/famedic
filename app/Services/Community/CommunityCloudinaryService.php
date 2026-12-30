<?php

namespace App\Services\Community;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Cargas firmadas directas desde el navegador a Cloudinary para Comunidad
 * (reutilizando las mismas variables de entorno que el Blog) más respaldo
 * local para imágenes cuando Cloudinary no está configurado.
 */
class CommunityCloudinaryService
{
    public function isConfigured(): bool
    {
        return filled($this->config('cloud_name'))
            && filled($this->config('api_key'))
            && filled($this->config('api_secret'));
    }

    public function localUploadsEnabled(): bool
    {
        return (bool) config('community.local_uploads', true);
    }

    public function cloudName(): string
    {
        return (string) $this->config('cloud_name');
    }

    public function folder(): string
    {
        return trim((string) $this->config('folder', 'famedic/community'), '/');
    }

    public function limitsForFrontend(): array
    {
        return [
            'cloudinary_configured' => $this->isConfigured(),
            'local_uploads_enabled' => $this->localUploadsEnabled(),
            'image' => [
                'max_bytes' => (int) config('community.media.image.max_bytes', 10 * 1024 * 1024),
                'mimes' => config('community.media.image.mimes', []),
                'formats' => config('community.media.image.formats', []),
            ],
            'video' => [
                'max_bytes' => (int) config('community.media.video.max_bytes', 200 * 1024 * 1024),
                'mimes' => config('community.media.video.mimes', []),
                'formats' => config('community.media.video.formats', []),
            ],
        ];
    }

    /**
     * Genera parámetros firmados de alcance limitado para que el admin suba
     * directo a Cloudinary sin exponer el api_secret.
     */
    public function createUploadTicket(string $kind, string $filename, int $bytes, ?string $mime = null): array
    {
        if (! $this->isConfigured()) {
            throw ValidationException::withMessages([
                'file' => ['Cloudinary no está configurado en este entorno.'],
            ]);
        }

        $spec = config("community.media.{$kind}");
        if (! is_array($spec)) {
            throw ValidationException::withMessages([
                'kind' => ['Tipo de archivo no permitido.'],
            ]);
        }

        $maxBytes = (int) ($spec['max_bytes'] ?? 0);
        if ($bytes < 1 || $bytes > $maxBytes) {
            $maxMb = round($maxBytes / (1024 * 1024));
            throw ValidationException::withMessages([
                'bytes' => ["El archivo supera el límite máximo permitido ({$maxMb} MB)."],
            ]);
        }

        $allowedMimes = (array) ($spec['mimes'] ?? []);
        if ($mime !== null && $mime !== '' && ! in_array(strtolower($mime), $allowedMimes, true)) {
            throw ValidationException::withMessages([
                'mime' => ['El formato del archivo no está permitido para '.$spec['label'].'.'],
            ]);
        }

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $allowedFormats = (array) ($spec['formats'] ?? []);
        if ($ext !== '' && ! in_array($ext, $allowedFormats, true)) {
            throw ValidationException::withMessages([
                'filename' => ['Extensión no permitida. Formatos válidos: '.implode(', ', $allowedFormats).'.'],
            ]);
        }

        $resourceType = (string) $spec['resource_type'];
        $publicId = $this->folder().'/'.$kind.'s/'.now()->format('Y/m').'/'.Str::ulid()->toBase32();

        $params = [
            'allowed_formats' => implode(',', $allowedFormats),
            'overwrite' => 'false',
            'public_id' => $publicId,
            'timestamp' => (string) now()->timestamp,
        ];

        $apiBase = rtrim((string) $this->config('api_base_url', 'https://api.cloudinary.com/v1_1'), '/');

        return [
            'kind' => $kind,
            'resource_type' => $resourceType,
            'public_id' => $publicId,
            'upload_url' => "{$apiBase}/{$this->cloudName()}/{$resourceType}/upload",
            'fields' => [
                ...$params,
                'api_key' => (string) $this->config('api_key'),
                'signature' => $this->sign($params),
            ],
        ];
    }

    /**
     * Verifica la firma devuelta por Cloudinary y normaliza la metadata del archivo.
     */
    public function verifyUploadedAsset(
        string $kind,
        string $publicId,
        int|string $version,
        string $signature,
        string $secureUrl,
        ?float $duration = null
    ): array {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Cloudinary is not configured.');
        }

        // Asegurar que el public_id pertenezca a nuestra carpeta de comunidad
        if (! str_starts_with($publicId, $this->folder().'/')) {
            throw ValidationException::withMessages([
                'public_id' => ['El identificador del recurso no pertenece al espacio de Comunidad.'],
            ]);
        }

        $expected = sha1("public_id={$publicId}&version={$version}".$this->config('api_secret'));
        if (! hash_equals($expected, $signature)) {
            throw ValidationException::withMessages([
                'signature' => ['La firma de verificación de Cloudinary no es válida.'],
            ]);
        }

        $deliveryBase = rtrim((string) $this->config('delivery_base_url', 'https://res.cloudinary.com'), '/');
        $expectedPrefix = "{$deliveryBase}/{$this->cloudName()}/";
        if (! str_starts_with($secureUrl, $expectedPrefix)) {
            throw ValidationException::withMessages([
                'secure_url' => ['La URL del recurso no coincide con la cuenta de Cloudinary configurada.'],
            ]);
        }

        $resourceType = $kind === 'video' ? 'video' : 'image';
        $thumbnailUrl = $kind === 'video'
            ? "{$deliveryBase}/{$this->cloudName()}/video/upload/so_1,f_jpg,q_auto,w_960/{$publicId}.jpg"
            : $secureUrl;

        return [
            'source' => 'cloudinary',
            'media_type' => $kind,
            'url' => $secureUrl,
            'thumbnail_url' => $thumbnailUrl,
            'cloudinary_public_id' => $publicId,
            'cloudinary_resource_type' => $resourceType,
            'duration_seconds' => $duration !== null ? max(0, (int) round($duration)) : null,
        ];
    }

    /**
     * Respaldo local para imágenes cuando Cloudinary no está configurado o el admin sube una portada rápida.
     */
    public function storeLocalImage(UploadedFile $file): array
    {
        $path = $file->store('community/images/'.now()->format('Y/m'), 'public');
        $url = Storage::disk('public')->url($path);

        return [
            'source' => 'local',
            'media_type' => 'image',
            'url' => $url,
            'thumbnail_url' => $url,
            'cloudinary_public_id' => null,
            'cloudinary_resource_type' => null,
        ];
    }

    private function sign(array $params): string
    {
        ksort($params);
        $pairs = [];
        foreach ($params as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $pairs[] = "{$key}={$value}";
        }

        return sha1(implode('&', $pairs).(string) $this->config('api_secret'));
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config("community.cloudinary.{$key}", $default);
    }
}
