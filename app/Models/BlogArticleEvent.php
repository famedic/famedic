<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlogArticleEvent extends Model
{
    public const EVENT_VIEW = 'view';

    public const EVENT_READ_PROGRESS = 'read_progress';

    public const EVENT_READ_COMPLETE = 'read_complete';

    public const EVENT_CTA_CLICK = 'cta_click';

    public const EVENT_TYPES = [
        self::EVENT_VIEW,
        self::EVENT_READ_PROGRESS,
        self::EVENT_READ_COMPLETE,
        self::EVENT_CTA_CLICK,
    ];

    public const SOURCE_DIRECT = 'direct';

    public const SOURCE_INTERNAL_SEARCH = 'internal_search';

    public const SOURCE_INTERNAL_BLOG = 'internal_blog';

    public const SOURCE_SEARCH_ENGINE = 'search_engine';

    public const SOURCE_SOCIAL = 'social';

    public const SOURCE_NEWSLETTER = 'newsletter';

    public const SOURCE_REFERRAL = 'referral';

    /** @var array<string, string> */
    public const SOURCES = [
        self::SOURCE_DIRECT => 'Directo',
        self::SOURCE_INTERNAL_SEARCH => 'Búsqueda interna',
        self::SOURCE_INTERNAL_BLOG => 'Navegación en el blog',
        self::SOURCE_SEARCH_ENGINE => 'Buscadores (Google/Bing)',
        self::SOURCE_SOCIAL => 'Redes sociales',
        self::SOURCE_NEWSLETTER => 'Boletín por correo',
        self::SOURCE_REFERRAL => 'Sitios de referencia',
    ];

    public const DEVICE_DESKTOP = 'desktop';

    public const DEVICE_MOBILE = 'mobile';

    public const DEVICE_TABLET = 'tablet';

    /** @var array<string, string> */
    public const DEVICES = [
        self::DEVICE_DESKTOP => 'Escritorio',
        self::DEVICE_MOBILE => 'Móvil',
        self::DEVICE_TABLET => 'Tableta',
    ];

    /** @var array<string, string> */
    public const CTA_POSITIONS = [
        'block_cta' => 'CTA dentro del artículo',
        'article_cta' => 'CTA al final del artículo',
        'sidebar_cta' => 'CTA lateral',
        'sticky_cta' => 'CTA flotante',
        'related_article' => 'Artículo relacionado',
        'newsletter_cta' => 'Boletín',
    ];

    protected $fillable = [
        'blog_article_id',
        'event_type',
        'visitor_token',
        'user_id',
        'session_key',
        'source',
        'referrer_host',
        'scroll_depth',
        'read_seconds',
        'cta_label',
        'cta_destination',
        'cta_position',
        'device_type',
        'ip_hash',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'scroll_depth' => 'integer',
            'read_seconds' => 'integer',
            'occurred_at' => 'datetime',
        ];
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(BlogArticle::class, 'blog_article_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
