<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Registro del formulario de boletín de Educación en Salud.
 *
 * user_id no nulo = suscripción vinculada a una cuenta Famedic (Usuario Famedic).
 * user_id nulo = visitante.
 */
class NewsletterSubscriber extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_UNSUBSCRIBED = 'unsubscribed';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Activo',
        self::STATUS_UNSUBSCRIBED => 'Dado de baja',
    ];

    public const SOURCES = [
        'health_education_home' => 'Home de Educación en Salud',
        'health_education_article' => 'Artículo',
        'health_education_articles' => 'Listado de artículos',
        'health_education' => 'Educación en Salud',
    ];

    public const TYPE_REGISTERED = 'registered';

    public const TYPE_VISITOR = 'visitor';

    public const TYPES = [
        self::TYPE_REGISTERED => 'Usuario Famedic',
        self::TYPE_VISITOR => 'Visitante',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'subscribed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where(fn (Builder $w) => $w
                ->where('email', 'like', '%'.$search.'%')
                ->orWhere('name', 'like', '%'.$search.'%')))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['type'] ?? null, fn (Builder $q, string $type) => $type === self::TYPE_REGISTERED
                ? $q->registered()
                : $q->visitors())
            ->when($filters['from'] ?? null, fn (Builder $q, string $from) => $q->whereDate('subscribed_at', '>=', $from))
            ->when($filters['to'] ?? null, fn (Builder $q, string $to) => $q->whereDate('subscribed_at', '<=', $to));
    }

    /** Suscripciones vinculadas a una cuenta Famedic. */
    public function scopeRegistered(Builder $query): Builder
    {
        return $query->whereNotNull('user_id');
    }

    /** Suscripciones de visitantes (sin cuenta vinculada). */
    public function scopeVisitors(Builder $query): Builder
    {
        return $query->whereNull('user_id');
    }

    public function isRegistered(): bool
    {
        return $this->user_id !== null;
    }

    public function type(): string
    {
        return $this->isRegistered() ? self::TYPE_REGISTERED : self::TYPE_VISITOR;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type()];
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(BlogArticle::class, 'blog_article_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
