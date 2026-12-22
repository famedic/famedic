<?php

namespace App\Support\Blog;

/**
 * Resuelve las credenciales de Cloudinary del blog desde variables de entorno.
 *
 * Nombres estándar: CLOUDINARY_CLOUD_NAME, CLOUDINARY_API_KEY, CLOUDINARY_API_SECRET
 * (o CLOUDINARY_URL=cloudinary://API_KEY:API_SECRET@CLOUD_NAME).
 * También acepta alias frecuentes (CLOUDINARY_PROJECT / CLOUDINARY_CLOUD,
 * CLOUDINARY_KEY, CLOUDINARY_SECRET) como respaldo, sin romper los estándar.
 */
final class CloudinaryEnv
{
    /**
     * @param  callable(string): mixed|null  $env
     * @return array{cloud_name: ?string, api_key: ?string, api_secret: ?string}
     */
    public static function resolve(?callable $env = null): array
    {
        $env ??= static fn (string $key) => env($key);

        $read = static function (array $keys) use ($env): ?string {
            foreach ($keys as $key) {
                $value = $env($key);
                if (is_string($value) || is_numeric($value)) {
                    $value = trim((string) $value, " \t\n\r\0\x0B\"'");
                    if ($value !== '') {
                        return $value;
                    }
                }
            }

            return null;
        };

        $fromUrl = ['cloud_name' => null, 'api_key' => null, 'api_secret' => null];
        $url = $read(['CLOUDINARY_URL']);
        if ($url !== null && preg_match('#^cloudinary://([^:]+):([^@]+)@([^/?]+)#', $url, $m)) {
            $fromUrl = [
                'api_key' => rawurldecode($m[1]),
                'api_secret' => rawurldecode($m[2]),
                'cloud_name' => $m[3],
            ];
        }

        return [
            'cloud_name' => $read(['CLOUDINARY_CLOUD_NAME', 'CLOUDINARY_PROJECT', 'CLOUDINARY_CLOUD']) ?? $fromUrl['cloud_name'],
            'api_key' => $read(['CLOUDINARY_API_KEY', 'CLOUDINARY_KEY']) ?? $fromUrl['api_key'],
            'api_secret' => $read(['CLOUDINARY_API_SECRET', 'CLOUDINARY_SECRET']) ?? $fromUrl['api_secret'],
        ];
    }
}
