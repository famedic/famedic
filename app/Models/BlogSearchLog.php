<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlogSearchLog extends Model
{
    public const SOURCE_PAGE = 'page';

    public const SOURCE_AUTOCOMPLETE = 'autocomplete';

    public const SOURCE_MODAL = 'modal';

    public const SOURCES = [
        self::SOURCE_PAGE,
        self::SOURCE_AUTOCOMPLETE,
        self::SOURCE_MODAL,
    ];

    protected $fillable = [
        'query',
        'normalized_query',
        'topic_slug',
        'results_count',
        'source',
        'clicked_article_id',
    ];

    protected function casts(): array
    {
        return [
            'results_count' => 'integer',
            'clicked_article_id' => 'integer',
        ];
    }

    public function clickedArticle(): BelongsTo
    {
        return $this->belongsTo(BlogArticle::class, 'clicked_article_id');
    }
}
