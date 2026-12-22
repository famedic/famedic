<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Recurso multimedia del blog alojado en Cloudinary (carpeta exclusiva del blog).
 *
 * delivery_type:
 *  - authenticated: privado; sólo se entrega con URL firmada (vista previa autorizada).
 *  - upload: público; se usa cuando algún artículo visible o perfil activo lo referencia.
 */
class BlogMedia extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready';

    public const DELIVERY_AUTHENTICATED = 'authenticated';

    public const DELIVERY_PUBLIC = 'upload';

    /** Archivo local en el disco "public" (seeders / entornos sin Cloudinary). public_id = ruta. */
    public const DELIVERY_LOCAL = 'local';

    public const LOCAL_DISK = 'public';

    protected $table = 'blog_media';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration' => 'float',
            'version' => 'integer',
            'confirmed_at' => 'datetime',
            'unreferenced_since' => 'datetime',
        ];
    }

    public function scopeReady(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_READY);
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY;
    }

    public function isPublic(): bool
    {
        return $this->delivery_type === self::DELIVERY_PUBLIC || $this->isLocal();
    }

    public function isLocal(): bool
    {
        return $this->delivery_type === self::DELIVERY_LOCAL;
    }

    public function uploadedBy(): BelongsTo
    {
        return $this->belongsTo(Administrator::class, 'uploaded_by_administrator_id');
    }

    public function articles(): BelongsToMany
    {
        return $this->belongsToMany(BlogArticle::class, 'blog_article_media', 'blog_media_id', 'blog_article_id');
    }

    public function authorProfiles(): HasMany
    {
        return $this->hasMany(BlogAuthorProfile::class, 'photo_media_id');
    }

    public function isReferenced(): bool
    {
        return $this->articles()->exists()
            || $this->authorProfiles()->exists()
            || BlogHomeSetting::query()->where('hero_media_id', $this->id)->exists()
            || NewsletterEmailTemplate::query()->where('banner_media_id', $this->id)->exists()
            || NewsletterEmailTemplate::query()->where('content_media_id', $this->id)->exists();
    }
}
