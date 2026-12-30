<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CommunityEvent extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';
    public const STATUS_PUBLISHED = 'published';

    public const TYPE_PRESENCIAL = 'presencial';
    public const TYPE_EN_LINEA = 'en_linea';
    public const TYPE_HIBRIDO = 'hibrido';

    protected $fillable = [
        'community_category_id',
        'title',
        'slug',
        'summary',
        'description',
        'event_type',
        'starts_at',
        'ends_at',
        'timezone',
        'venue_name',
        'address',
        'city',
        'map_url',
        'online_url',
        'registration_url',
        'registration_label',
        'capacity',
        'is_free',
        'price_label',
        'cover_image_url',
        'cover_cloudinary_public_id',
        'status',
        'is_featured',
        'published_at',
        'seo_title',
        'seo_description',
        'created_by',
        'updated_by',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'published_at' => 'datetime',
        'capacity' => 'integer',
        'is_free' => 'boolean',
        'is_featured' => 'boolean',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(CommunityCategory::class, 'community_category_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(CommunityEventMedia::class)->orderBy('sort_order')->orderBy('id');
    }

    public function videos(): HasMany
    {
        return $this->hasMany(CommunityVideo::class)->orderBy('sort_order')->orderBy('id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_PUBLISHED)
            ->where(function (Builder $q) {
                $q->whereNull('published_at')->orWhere('published_at', '<=', now());
            });
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_DRAFT);
    }

    /**
     * Próximos: derivados estrictamente de la fecha (ends_at o starts_at >= ahora).
     */
    public function scopeUpcoming(Builder $query, ?CarbonInterface $reference = null): Builder
    {
        $now = $reference ?? now();

        return $query->whereRaw('COALESCE(ends_at, starts_at) >= ?', [$now]);
    }

    /**
     * Pasados: derivados estrictamente de la fecha (ends_at o starts_at < ahora).
     */
    public function scopePast(Builder $query, ?CarbonInterface $reference = null): Builder
    {
        $now = $reference ?? now();

        return $query->whereRaw('COALESCE(ends_at, starts_at) < ?', [$now]);
    }

    public function isUpcoming(?CarbonInterface $reference = null): bool
    {
        $now = $reference ?? now();
        $boundary = $this->ends_at ?? $this->starts_at;

        return $boundary !== null && $boundary->greaterThanOrEqualTo($now);
    }

    public function isPast(?CarbonInterface $reference = null): bool
    {
        return ! $this->isUpcoming($reference);
    }

    public function isPubliclyVisible(): bool
    {
        if ($this->status !== self::STATUS_PUBLISHED) {
            return false;
        }

        return $this->published_at === null || $this->published_at->lessThanOrEqualTo(now());
    }

    public static function typeLabel(?string $type): string
    {
        return match ($type) {
            self::TYPE_EN_LINEA => 'En línea',
            self::TYPE_HIBRIDO => 'Híbrido',
            default => 'Presencial',
        };
    }
}
