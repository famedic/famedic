<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Perfil público de autor. Es independiente de la cuenta administradora:
 * sólo expone nombre, titular, foto y biografía (nunca correo, teléfono, etc.).
 */
class BlogAuthorProfile extends Model
{
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(Administrator::class);
    }

    public function photo(): BelongsTo
    {
        return $this->belongsTo(BlogMedia::class, 'photo_media_id');
    }

    public function articles(): HasMany
    {
        return $this->hasMany(BlogArticle::class, 'blog_author_profile_id');
    }

    public function publicArticles(): HasMany
    {
        return $this->articles()->publiclyVisible();
    }

    public function isOwnedBy(?Administrator $administrator): bool
    {
        return $administrator !== null
            && $this->administrator_id !== null
            && (int) $this->administrator_id === (int) $administrator->id;
    }
}
