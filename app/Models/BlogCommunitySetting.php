<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Configuración global de comentarios y reacciones de Educación en Salud (singleton).
 */
class BlogCommunitySetting extends Model
{
    protected $guarded = [];

    protected $attributes = [
        'comments_enabled' => true,
        'comments_visible' => true,
        'comments_allow_visitors' => true,
        'comments_require_moderation' => true,
        'reactions_enabled' => true,
    ];

    protected function casts(): array
    {
        return [
            'comments_enabled' => 'boolean',
            'comments_visible' => 'boolean',
            'comments_allow_visitors' => 'boolean',
            'comments_require_moderation' => 'boolean',
            'reactions_enabled' => 'boolean',
        ];
    }

    public static function current(): self
    {
        return static::query()->first() ?? new static;
    }
}
