<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomePageArticle extends Model
{
    protected $fillable = [
        'badge',
        'title',
        'excerpt',
        'image_path',
        'url',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
