<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Plantilla configurable (con vigencia por temporada) para el correo de
 * bienvenida del boletín de Educación en Salud.
 */
class NewsletterEmailTemplate extends Model
{
    public const PRESET_CLASSIC = 'classic';

    public const PRESET_SPRING = 'spring';

    public const PRESET_SUMMER = 'summer';

    public const PRESET_AUTUMN = 'autumn';

    public const PRESET_WINTER = 'winter';

    public const PRESET_CUSTOM = 'custom';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'show_source_context' => 'boolean',
            'show_recommended_articles' => 'boolean',
            'priority' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function bannerMedia(): BelongsTo
    {
        return $this->belongsTo(BlogMedia::class, 'banner_media_id');
    }

    public function contentMedia(): BelongsTo
    {
        return $this->belongsTo(BlogMedia::class, 'content_media_id');
    }
}
