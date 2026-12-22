<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ajustes editables del home de Educación en Salud (una fila por clave).
 */
class BlogHomeSetting extends Model
{
    public const HOME = 'health_education_home';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }

    public static function home(): self
    {
        return static::query()->firstOrNew(['key' => self::HOME]);
    }

    public function heroMedia(): BelongsTo
    {
        return $this->belongsTo(BlogMedia::class, 'hero_media_id');
    }
}
