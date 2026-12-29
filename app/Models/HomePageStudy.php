<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomePageStudy extends Model
{
    protected $fillable = [
        'badge',
        'title',
        'description',
        'category',
        'original_price',
        'price',
        'cta_label',
        'cta_url',
        'cart_url',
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
