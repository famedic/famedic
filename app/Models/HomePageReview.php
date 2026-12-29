<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HomePageReview extends Model
{
    protected $fillable = [
        'author_name',
        'author_initial',
        'rating',
        'quote',
        'source_label',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'rating' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
