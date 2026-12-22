<?php

namespace App\Services\Blog\Cloudinary;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Cliente mínimo de Cloudinary para el blog (sin SDK adicional).
 *
 * Usa la Upload API firmada (SHA-1, parámetros ordenados + api_secret), la
 * Admin API con autenticación básica y URLs de entrega firmadas para recursos
 * de tipo "authenticated". El api_secret nunca sale del servidor.
 */
class CloudinaryClient
{
    public function isConfigured(): bool
    {
        return filled($this->config('cloud_name'))
            && filled($this->config('api_key'))
            && filled($this->config('api_secret'));
    }

    public function cloudName(): string
    {
        return (string) $this->config('cloud_name');
    }

    public function folder(): string
    {
        return (string) $this->config('folder', 'famedic/blog');
    }

    /**
     * Parámetros firmados para que el navegador suba directamente a Cloudinary.
     * La firma sólo cubre este public_id, tipo de entrega y formatos: no puede
     * reutilizarse para otro recurso, y Cloudinary la rechaza tras 1 hora.
     */
    public function signedUploadParameters(string $publicId, string $resourceType, array $allowedFormats): array
    {
        $this->ensureConfigured();

        $params = [
            'public_id' => $publicId,
            'type' => 'authenticated',
            'timestamp' => (string) now()->timestamp,
            'allowed_formats' => implode(',', $allowedFormats),
            'overwrite' => 'false',
        ];

        return [
            'upload_url' => $this->apiUrl("{$resourceType}/upload"),
            'fields' => [
                ...$params,
                'api_key' => (string) $this->config('api_key'),
                'signature' => $this->sign($params),
            ],
        ];
    }

    /**
     * Verifica la firma que Cloudinary devuelve en la respuesta de carga.
     */
    public function verifyUploadSignature(string $publicId, int|string $version, string $signature): bool
    {
        $this->ensureConfigured();

        $expected = sha1("public_id={$publicId}&version={$version}".$this->config('api_secret'));

        return hash_equals($expected, $signature);
    }

    /**
     * Detalles autoritativos del recurso (formato, bytes, dimensiones).
     */
    public function resource(string $resourceType, string $deliveryType, string $publicId): ?array
    {
        $this->ensureConfigured();

        $response = Http::withBasicAuth((string) $this->config('api_key'), (string) $this->config('api_secret'))
            ->timeout((int) $this->config('timeout', 20))
            ->acceptJson()
            ->get($this->apiUrl("resources/{$resourceType}/{$deliveryType}/".$this->encodePublicId($publicId)));

        if ($response->status() === 404) {
            return null;
        }

        if (! $response->successful()) {
            throw new RuntimeException('Cloudinary resource lookup failed with status '.$response->status());
        }

        return $response->json();
    }

    /**
     * Cambia el tipo de entrega (authenticated <-> upload) conservando el public_id.
     */
    public function changeDeliveryType(string $resourceType, string $publicId, string $fromType, string $toType): array
    {
        $this->ensureConfigured();

        $params = [
            'from_public_id' => $publicId,
            'to_public_id' => $publicId,
            'type' => $fromType,
            'to_type' => $toType,
            'invalidate' => 'true',
            'overwrite' => 'false',
            'timestamp' => (string) now()->timestamp,
        ];

        $response = Http::asForm()
            ->timeout((int) $this->config('timeout', 20))
            ->acceptJson()
            ->post($this->apiUrl("{$resourceType}/rename"), [
                ...$params,
                'api_key' => (string) $this->config('api_key'),
                'signature' => $this->sign($params),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Cloudinary rename failed with status '.$response->status());
        }

        return $response->json() ?? [];
    }

    public function destroy(string $resourceType, string $deliveryType, string $publicId): bool
    {
        $this->ensureConfigured();

        $params = [
            'public_id' => $publicId,
            'type' => $deliveryType,
            'invalidate' => 'true',
            'timestamp' => (string) now()->timestamp,
        ];

        $response = Http::asForm()
            ->timeout((int) $this->config('timeout', 20))
            ->acceptJson()
            ->post($this->apiUrl("{$resourceType}/destroy"), [
                ...$params,
                'api_key' => (string) $this->config('api_key'),
                'signature' => $this->sign($params),
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Cloudinary destroy failed with status '.$response->status());
        }

        return in_array($response->json('result'), ['ok', 'not found'], true);
    }

    /**
     * URL de entrega. Para "authenticated" agrega la firma s--XXXXXXXX--
     * calculada en servidor; sin ella Cloudinary rechaza la solicitud.
     */
    public function deliveryUrl(
        string $resourceType,
        string $deliveryType,
        string $publicId,
        ?string $format,
        ?int $version,
        ?string $transformation = null,
    ): string {
        $source = $this->encodePublicId($publicId).($format ? '.'.$format : '');
        $segments = [];

        if ($deliveryType === 'authenticated') {
            $toSign = implode('/', array_filter([$transformation, $publicId.($format ? '.'.$format : '')]));
            $segments[] = 's--'.substr(rtrim(strtr(base64_encode(sha1($toSign.$this->config('api_secret'), true)), '+/', '-_'), '='), 0, 8).'--';
        }

        if ($transformation) {
            $segments[] = $transformation;
        }

        if ($version) {
            $segments[] = 'v'.$version;
        }

        $segments[] = $source;

        return implode('/', [
            (string) $this->config('delivery_base_url', 'https://res.cloudinary.com'),
            $this->cloudName(),
            $resourceType,
            $deliveryType,
            ...$segments,
        ]);
    }

    public function sign(array $params): string
    {
        $params = array_filter($params, fn ($value) => $value !== null && $value !== '');
        ksort($params);

        $toSign = collect($params)
            ->map(fn ($value, $key) => $key.'='.(is_array($value) ? implode(',', $value) : $value))
            ->implode('&');

        return sha1($toSign.$this->config('api_secret'));
    }

    private function apiUrl(string $path): string
    {
        return (string) $this->config('api_base_url', 'https://api.cloudinary.com/v1_1').'/'.$this->cloudName().'/'.$path;
    }

    private function encodePublicId(string $publicId): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $publicId)));
    }

    private function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new CloudinaryNotConfiguredException('Cloudinary no está configurado para el blog.');
        }
    }

    private function config(string $key, mixed $default = null): mixed
    {
        return config("blog.cloudinary.{$key}", $default);
    }
}
