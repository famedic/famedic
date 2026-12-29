<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomePageSlide extends Model
{
    protected $fillable = [
        'title',
        'subtitle',
        'cta_label',
        'cta_url',
        'image_path',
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
