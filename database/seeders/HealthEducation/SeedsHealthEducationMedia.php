<?php

namespace Database\Seeders\HealthEducation;

use App\Models\BlogMedia;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Copia las imágenes de database/seeders/assets/health-education al disco
 * "public" y registra (o actualiza) su medio local. Idempotente.
 */
trait SeedsHealthEducationMedia
{
    protected function seedImage(string $name, ?string $originalName = null): BlogMedia
    {
        $source = database_path('seeders/assets/health-education/'.$name.'.webp');

        if (! is_file($source)) {
            throw new RuntimeException("No existe la imagen del seeder: {$source}");
        }

        $path = 'health-education/'.$name.'.webp';
        $disk = Storage::disk(BlogMedia::LOCAL_DISK);
        $contents = file_get_contents($source);

        if (! $disk->exists($path) || $disk->size($path) !== strlen($contents)) {
            $disk->put($path, $contents);
        }

        $size = @getimagesize($source) ?: [null, null];

        return BlogMedia::query()->updateOrCreate(
            ['public_id' => $path],
            [
                'kind' => 'image',
                'resource_type' => 'image',
                'delivery_type' => BlogMedia::DELIVERY_LOCAL,
                'status' => BlogMedia::STATUS_READY,
                'format' => 'webp',
                'mime' => 'image/webp',
                'bytes' => strlen($contents),
                'width' => $size[0] ?? null,
                'height' => $size[1] ?? null,
                'original_filename' => $originalName ?? $name.'.webp',
                'confirmed_at' => now(),
                'unreferenced_since' => null,
            ],
        );
    }
}
