<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CommunitySetting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    protected $casts = [
        'value' => 'array',
    ];
}
