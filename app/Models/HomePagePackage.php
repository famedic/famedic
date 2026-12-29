<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomePagePackage extends Model
{
    protected $fillable = [
        'title',
        'subtitle',
        'image_path',
        'secondary_image_path',
        'items',
        'original_price',
        'price',
        'discount_percent',
        'discount_label',
        'cta_label',
        'cta_url',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'items' => 'array',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
