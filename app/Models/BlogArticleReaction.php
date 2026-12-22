<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlogArticleReaction extends Model
{
    public const TYPE_USEFUL = 'useful';

    public const TYPE_HELPFUL = 'helpful';

    public const TYPE_INSIGHTFUL = 'insightful';

    public const TYPE_INTERESTED = 'interested';

    public const TYPES = [
        self::TYPE_USEFUL,
        self::TYPE_HELPFUL,
        self::TYPE_INSIGHTFUL,
        self::TYPE_INTERESTED,
    ];

    protected $guarded = [];

    public function article(): BelongsTo
    {
        return $this->belongsTo(BlogArticle::class, 'blog_article_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
