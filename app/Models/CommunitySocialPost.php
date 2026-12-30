<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CommunitySocialPost extends Model
{
    protected $fillable = [
        'platform',
        'title',
        'url',
        'embed_url',
        'caption',
        'thumbnail_url',
        'is_published',
        'sort_order',
    ];

    protected $casts = [
        'is_published' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_published', true)->orderBy('sort_order')->orderByDesc('id');
    }

    public static function platformLabel(?string $platform): string
    {
        return match ($platform) {
            'instagram' => 'Instagram',
            'facebook' => 'Facebook',
            'tiktok' => 'TikTok',
            'linkedin' => 'LinkedIn',
            'x' => 'X (Twitter)',
            'youtube' => 'YouTube',
            default => 'Red social',
        };
    }
}
