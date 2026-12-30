<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityEventMedia extends Model
{
    protected $table = 'community_event_media';

    protected $fillable = [
        'community_event_id',
        'media_type',
        'source',
        'url',
        'embed_url',
        'thumbnail_url',
        'cloudinary_public_id',
        'cloudinary_resource_type',
        'duration_seconds',
        'caption',
        'sort_order',
    ];

    protected $casts = [
        'duration_seconds' => 'integer',
        'sort_order' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(CommunityEvent::class, 'community_event_id');
    }
}
