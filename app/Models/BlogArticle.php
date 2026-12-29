<?php

namespace App\Models;

use App\Enums\BlogArticleStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BlogArticle extends Model
{
    use HasFactory;

    public const COMMENTS_MODE_INHERIT = 'inherit';

    public const COMMENTS_MODE_ENABLED = 'enabled';

    public const COMMENTS_MODE_DISABLED = 'disabled';

    public const COMMENTS_MODE_HIDDEN = 'hidden';

    public const COMMENTS_MODES = [
        self::COMMENTS_MODE_INHERIT,
        self::COMMENTS_MODE_ENABLED,
        self::COMMENTS_MODE_DISABLED,
        self::COMMENTS_MODE_HIDDEN,
    ];

    public const REACTIONS_MODE_INHERIT = 'inherit';

    public const REACTIONS_MODE_ENABLED = 'enabled';

    public const REACTIONS_MODE_DISABLED = 'disabled';

    public const REACTIONS_MODES = [
        self::REACTIONS_MODE_INHERIT,
        self::REACTIONS_MODE_ENABLED,
        self::REACTIONS_MODE_DISABLED,
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        // Invalida la cache de Articulos recientes del home al crear, editar o borrar un articulo.
        static::saved(fn () => \App\Services\HomeRecentArticlesService::bumpCacheVersion());
        static::deleted(fn () => \App\Services\HomeRecentArticlesService::bumpCacheVersion());
    }

    protected function casts(): array
    {
        return [
            'content' => 'array',
            'status' => BlogArticleStatus::class,
            'published_at' => 'datetime',
            'first_published_at' => 'datetime',
        ];
    }

    /**
     * Criterio ÚNICO de visibilidad pública del blog. Lo usan las rutas
     * públicas, los listados, los artículos relacionados, las redirecciones
     * de slugs históricos y el sitemap. No dupliques esta condición.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where($query->qualifyColumn('status'), BlogArticleStatus::Published->value)
            ->whereNotNull($query->qualifyColumn('published_at'))
            ->where($query->qualifyColumn('published_at'), '<=', now());
    }

    public function isPubliclyVisible(): bool
    {
        return $this->status === BlogArticleStatus::Published
            && $this->published_at !== null
            && $this->published_at->lte(now());
    }

    public function isPublished(): bool
    {
        return $this->status === BlogArticleStatus::Published;
    }

    public function hasBeenPublished(): bool
    {
        return $this->first_published_at !== null;
    }

    public function blocks(): array
    {
        $content = $this->content ?? [];

        return array_values($content['blocks'] ?? []);
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['search'] ?? null, fn (Builder $q, string $search) => $q->where('title', 'like', '%'.$search.'%'))
            ->when($filters['status'] ?? null, fn (Builder $q, string $status) => $q->where('status', $status))
            ->when($filters['category'] ?? null, fn (Builder $q, $categoryId) => $q->where('blog_category_id', $categoryId))
            ->when($filters['author'] ?? null, fn (Builder $q, $authorId) => $q->where('blog_author_profile_id', $authorId));
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(BlogAuthorProfile::class, 'blog_author_profile_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(BlogMedia::class, 'cover_media_id');
    }

    public function media(): BelongsToMany
    {
        return $this->belongsToMany(BlogMedia::class, 'blog_article_media', 'blog_article_id', 'blog_media_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Administrator::class, 'created_by_administrator_id');
    }

    public function updatedBy(): BelongsTo
    {
        return $this->belongsTo(Administrator::class, 'updated_by_administrator_id');
    }

    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(Administrator::class, 'published_by_administrator_id');
    }

    public function comments(): HasMany
    {
        return $this->hasMany(BlogComment::class, 'blog_article_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BlogArticleEvent::class, 'blog_article_id');
    }

    public function reactions(): HasMany
    {
        return $this->hasMany(BlogArticleReaction::class, 'blog_article_id');
    }
}
