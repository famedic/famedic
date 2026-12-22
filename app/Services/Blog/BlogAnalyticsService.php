<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogArticleEvent;
use App\Models\BlogArticleReaction;
use App\Models\BlogComment;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Analítica interna ligera y privada para Educación en Salud.
 * Registra vistas, avance/lectura completa y clics en CTA sin scripts externos ni PII.
 */
class BlogAnalyticsService
{
    public const VIEW_DEDUP_MINUTES = 30;

    public const MAX_READ_SECONDS = 3600;

    /** @var array<string, string> */
    public const RANGES = [
        '7d' => 'Últimos 7 días',
        '30d' => 'Últimos 30 días',
        '90d' => 'Últimos 90 días',
        'all' => 'Todo el historial',
    ];

    /** @var list<string> */
    private const BOT_PATTERNS = [
        'bot',
        'crawler',
        'spider',
        'headless',
        'slurp',
        'bingpreview',
        'facebookexternalhit',
        'lighthouse',
        'pagespeed',
        'pingdom',
        'uptimerobot',
        'semrush',
        'ahrefs',
        'mj12bot',
        'yandexbot',
    ];

    /** @var list<string> */
    private const SEARCH_ENGINE_HOSTS = [
        'google.',
        'bing.com',
        'duckduckgo.com',
        'search.yahoo.',
        'yahoo.com',
        'ecosia.org',
        'search.brave.com',
        'yandex.',
        'baidu.com',
    ];

    /** @var list<string> */
    private const SOCIAL_HOSTS = [
        'facebook.com',
        'fb.com',
        'fb.me',
        'instagram.com',
        'whatsapp.com',
        'wa.me',
        't.co',
        'x.com',
        'twitter.com',
        'linkedin.com',
        'lnkd.in',
        'tiktok.com',
        'youtube.com',
        'youtu.be',
        'pinterest.',
        'reddit.com',
    ];

    public function isBotUserAgent(?string $userAgent): bool
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return false;
        }

        $lower = Str::lower($userAgent);

        foreach (self::BOT_PATTERNS as $pattern) {
            if (str_contains($lower, $pattern)) {
                return true;
            }
        }

        return false;
    }

    public function detectDeviceType(?string $userAgent): string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return BlogArticleEvent::DEVICE_DESKTOP;
        }

        $lower = Str::lower($userAgent);

        if (preg_match('/ipad|tablet|playbook|silk|(android(?!.*mobile))/i', $lower)) {
            return BlogArticleEvent::DEVICE_TABLET;
        }

        if (preg_match('/mobile|iphone|ipod|blackberry|opera mini|iemobile|wpdesktop|android.*mobile/i', $lower)) {
            return BlogArticleEvent::DEVICE_MOBILE;
        }

        return BlogArticleEvent::DEVICE_DESKTOP;
    }

    public function hashIp(?string $ip): ?string
    {
        if ($ip === null || trim($ip) === '') {
            return null;
        }

        return hash_hmac('sha256', trim($ip), (string) config('app.key', 'famedic-blog'));
    }

    /**
     * Clasifica la fuente de tráfico a partir de UTM, referrer y pista opcional.
     *
     * @return array{source: string, referrer_host: ?string}
     */
    public function classifySource(
        ?string $referrer,
        ?string $utmSource,
        ?string $utmMedium,
        ?string $sourceHint,
        string $appHost,
    ): array {
        $utmSourceNorm = Str::lower(trim((string) $utmSource));
        $utmMediumNorm = Str::lower(trim((string) $utmMedium));
        $referrerHost = null;

        if ($referrer !== null && trim($referrer) !== '') {
            $parsedHost = parse_url(trim($referrer), PHP_URL_HOST);
            if (is_string($parsedHost) && $parsedHost !== '') {
                $referrerHost = Str::limit(Str::lower($parsedHost), 191, '');
            }
        }

        if (
            in_array($utmMediumNorm, ['email', 'newsletter', 'boletin', 'mail'], true)
            || in_array($utmSourceNorm, ['newsletter', 'boletin', 'email'], true)
        ) {
            return ['source' => BlogArticleEvent::SOURCE_NEWSLETTER, 'referrer_host' => $referrerHost];
        }

        if (
            in_array($utmMediumNorm, ['social', 'social-media', 'paid-social'], true)
            || in_array($utmSourceNorm, ['facebook', 'instagram', 'whatsapp', 'twitter', 'x', 'linkedin', 'tiktok', 'youtube'], true)
        ) {
            return ['source' => BlogArticleEvent::SOURCE_SOCIAL, 'referrer_host' => $referrerHost];
        }

        if ($referrerHost !== null) {
            $normalizedAppHost = Str::lower(trim($appHost));
            $isSameHost = $normalizedAppHost !== '' && ($referrerHost === $normalizedAppHost || str_ends_with($referrerHost, '.'.$normalizedAppHost));

            if ($isSameHost) {
                $path = Str::lower((string) parse_url(trim((string) $referrer), PHP_URL_PATH));
                $queryString = (string) parse_url(trim((string) $referrer), PHP_URL_QUERY);
                parse_str($queryString, $queryParams);

                $hasSearchParam = ! empty($queryParams['q']) || ! empty($queryParams['busqueda']) || ! empty($queryParams['search']);

                if ($hasSearchParam && (str_starts_with($path, '/educacion-en-salud') || str_starts_with($path, '/blog'))) {
                    return ['source' => BlogArticleEvent::SOURCE_INTERNAL_SEARCH, 'referrer_host' => $referrerHost];
                }

                if (str_starts_with($path, '/educacion-en-salud') || str_starts_with($path, '/blog')) {
                    return ['source' => BlogArticleEvent::SOURCE_INTERNAL_BLOG, 'referrer_host' => $referrerHost];
                }

                return ['source' => BlogArticleEvent::SOURCE_DIRECT, 'referrer_host' => $referrerHost];
            }

            foreach (self::SEARCH_ENGINE_HOSTS as $host) {
                if (str_contains($referrerHost, $host)) {
                    return ['source' => BlogArticleEvent::SOURCE_SEARCH_ENGINE, 'referrer_host' => $referrerHost];
                }
            }

            foreach (self::SOCIAL_HOSTS as $host) {
                if (str_contains($referrerHost, $host)) {
                    return ['source' => BlogArticleEvent::SOURCE_SOCIAL, 'referrer_host' => $referrerHost];
                }
            }

            return ['source' => BlogArticleEvent::SOURCE_REFERRAL, 'referrer_host' => $referrerHost];
        }

        if ($sourceHint !== null && array_key_exists($sourceHint, BlogArticleEvent::SOURCES)) {
            return ['source' => $sourceHint, 'referrer_host' => null];
        }

        return ['source' => BlogArticleEvent::SOURCE_DIRECT, 'referrer_host' => null];
    }

    /**
     * Registra un evento de analítica para un artículo publicado.
     *
     * @param  array<string, mixed>  $payload
     */
    public function recordEvent(
        BlogArticle $article,
        array $payload,
        ?User $user,
        ?string $visitorToken,
        ?string $ip,
        ?string $userAgent,
        string $appHost,
    ): ?BlogArticleEvent {
        if ($this->isBotUserAgent($userAgent)) {
            return null;
        }

        $eventType = (string) ($payload['event_type'] ?? '');
        if (! in_array($eventType, BlogArticleEvent::EVENT_TYPES, true)) {
            return null;
        }

        $now = now();
        $sessionKey = isset($payload['session_key']) && is_string($payload['session_key']) && trim($payload['session_key']) !== ''
            ? Str::limit(trim($payload['session_key']), 64, '')
            : null;

        $scrollDepth = isset($payload['scroll_depth']) && $payload['scroll_depth'] !== null
            ? max(0, min(100, (int) $payload['scroll_depth']))
            : null;

        $readSeconds = isset($payload['read_seconds']) && $payload['read_seconds'] !== null
            ? max(0, min(self::MAX_READ_SECONDS, (int) $payload['read_seconds']))
            : null;

        if ($eventType === BlogArticleEvent::EVENT_VIEW) {
            $dedupSince = $now->copy()->subMinutes(self::VIEW_DEDUP_MINUTES);
            $exists = BlogArticleEvent::query()
                ->where('blog_article_id', $article->id)
                ->where('event_type', BlogArticleEvent::EVENT_VIEW)
                ->where('occurred_at', '>=', $dedupSince)
                ->when(
                    $user !== null,
                    fn (Builder $q) => $q->where('user_id', $user->id),
                    fn (Builder $q) => $visitorToken !== null
                        ? $q->whereNull('user_id')->where('visitor_token', $visitorToken)
                        : $q->whereRaw('1 = 0')
                )
                ->exists();

            if ($exists) {
                return null;
            }
        }

        if ($eventType === BlogArticleEvent::EVENT_READ_COMPLETE) {
            $existingComplete = BlogArticleEvent::query()
                ->where('blog_article_id', $article->id)
                ->where('event_type', BlogArticleEvent::EVENT_READ_COMPLETE)
                ->when(
                    $sessionKey !== null,
                    fn (Builder $q) => $q->where('session_key', $sessionKey),
                    function (Builder $q) use ($now, $user, $visitorToken) {
                        $q->where('occurred_at', '>=', $now->copy()->subMinutes(self::VIEW_DEDUP_MINUTES));
                        if ($user !== null) {
                            $q->where('user_id', $user->id);
                        } elseif ($visitorToken !== null) {
                            $q->whereNull('user_id')->where('visitor_token', $visitorToken);
                        } else {
                            $q->whereRaw('1 = 0');
                        }
                    }
                )
                ->first();

            if ($existingComplete) {
                $existingComplete->forceFill([
                    'scroll_depth' => max((int) ($existingComplete->scroll_depth ?? 0), (int) ($scrollDepth ?? 0)),
                    'read_seconds' => max((int) ($existingComplete->read_seconds ?? 0), (int) ($readSeconds ?? 0)),
                ])->save();

                return $existingComplete;
            }
        }

        if ($eventType === BlogArticleEvent::EVENT_READ_PROGRESS && $sessionKey !== null) {
            $existingProgress = BlogArticleEvent::query()
                ->where('blog_article_id', $article->id)
                ->where('event_type', BlogArticleEvent::EVENT_READ_PROGRESS)
                ->where('session_key', $sessionKey)
                ->first();

            if ($existingProgress) {
                $existingProgress->forceFill([
                    'scroll_depth' => max((int) ($existingProgress->scroll_depth ?? 0), (int) ($scrollDepth ?? 0)),
                    'read_seconds' => max((int) ($existingProgress->read_seconds ?? 0), (int) ($readSeconds ?? 0)),
                    'occurred_at' => $now,
                ])->save();

                return $existingProgress;
            }
        }

        $classified = $this->classifySource(
            isset($payload['referrer']) ? (string) $payload['referrer'] : null,
            isset($payload['utm_source']) ? (string) $payload['utm_source'] : null,
            isset($payload['utm_medium']) ? (string) $payload['utm_medium'] : null,
            isset($payload['source_hint']) ? (string) $payload['source_hint'] : null,
            $appHost,
        );

        $ctaLabel = isset($payload['cta_label']) && is_string($payload['cta_label']) && trim($payload['cta_label']) !== ''
            ? Str::limit(trim(strip_tags($payload['cta_label'])), 160, '')
            : null;
        $ctaDestination = isset($payload['cta_destination']) && is_string($payload['cta_destination']) && trim($payload['cta_destination']) !== ''
            ? Str::limit(trim($payload['cta_destination']), 255, '')
            : null;
        $ctaPosition = isset($payload['cta_position']) && is_string($payload['cta_position']) && trim($payload['cta_position']) !== ''
            ? Str::limit(trim($payload['cta_position']), 64, '')
            : null;

        return BlogArticleEvent::create([
            'blog_article_id' => $article->id,
            'event_type' => $eventType,
            'visitor_token' => $user ? null : $visitorToken,
            'user_id' => $user?->id,
            'session_key' => $sessionKey,
            'source' => $classified['source'],
            'referrer_host' => $classified['referrer_host'],
            'scroll_depth' => $scrollDepth,
            'read_seconds' => $readSeconds,
            'cta_label' => $ctaLabel,
            'cta_destination' => $ctaDestination,
            'cta_position' => $ctaPosition,
            'device_type' => $this->detectDeviceType($userAgent),
            'ip_hash' => $this->hashIp($ip),
            'occurred_at' => $now,
        ]);
    }

    public function normalizeRange(?string $range): string
    {
        return array_key_exists((string) $range, self::RANGES) ? (string) $range : '30d';
    }

    /**
     * Calcula todas las métricas del panel de analítica interna.
     *
     * @return array<string, mixed>
     */
    public function dashboard(string $range = '30d', ?int $categoryId = null, ?int $articleId = null): array
    {
        $range = $this->normalizeRange($range);
        [$since, $until, $prevSince, $prevUntil] = $this->resolvePeriodBounds($range);

        $current = $this->periodSummary($since, $until, $categoryId, $articleId);
        $previous = $prevSince !== null && $prevUntil !== null
            ? $this->periodSummary($prevSince, $prevUntil, $categoryId, $articleId)
            : null;

        $kpis = [
            'views' => $current['views'],
            'views_delta_pct' => $previous !== null ? $this->deltaPct($current['views'], $previous['views']) : null,
            'unique_readers' => $current['unique_readers'],
            'unique_readers_delta_pct' => $previous !== null ? $this->deltaPct($current['unique_readers'], $previous['unique_readers']) : null,
            'read_completes' => $current['read_completes'],
            'completion_rate' => $current['completion_rate'],
            'avg_read_seconds' => $current['avg_read_seconds'],
            'cta_clicks' => $current['cta_clicks'],
            'cta_clicks_delta_pct' => $previous !== null ? $this->deltaPct($current['cta_clicks'], $previous['cta_clicks']) : null,
            'ctr' => $current['ctr'],
            'reactions_count' => $this->countReactions($since, $until, $categoryId, $articleId),
            'comments_count' => $this->countComments($since, $until, $categoryId, $articleId),
            'newsletter_subscribers_count' => $this->countNewsletterSubscribers($since, $until, $categoryId, $articleId),
        ];

        return [
            'range' => $range,
            'kpis' => $kpis,
            'daily' => $this->dailySeries($range, $since, $until, $categoryId, $articleId),
            'top_articles' => $this->articlePerformance($since, $until, $categoryId, $articleId, 20),
            'sources' => $this->sourceBreakdown($since, $until, $categoryId, $articleId),
            'devices' => $this->deviceBreakdown($since, $until, $categoryId, $articleId),
            'top_ctas' => $this->topCtas($since, $until, $categoryId, $articleId, 15),
        ];
    }

    /**
     * Filas de rendimiento por artículo para exportación CSV.
     *
     * @return list<array<string, mixed>>
     */
    public function exportArticleRows(string $range = '30d', ?int $categoryId = null, ?int $articleId = null): array
    {
        $range = $this->normalizeRange($range);
        [$since, $until] = $this->resolvePeriodBounds($range);

        return $this->articlePerformance($since, $until, $categoryId, $articleId, null);
    }

    /**
     * @return array{0: ?Carbon, 1: Carbon, 2: ?Carbon, 3: ?Carbon}
     */
    private function resolvePeriodBounds(string $range): array
    {
        $until = now();

        if ($range === 'all') {
            return [null, $until, null, null];
        }

        $days = match ($range) {
            '7d' => 7,
            '90d' => 90,
            default => 30,
        };

        $since = $until->copy()->subDays($days)->startOfDay();
        $prevUntil = $since->copy()->subSecond();
        $prevSince = $since->copy()->subDays($days);

        return [$since, $until, $prevSince, $prevUntil];
    }

    private function baseEventsQuery(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): Builder
    {
        return BlogArticleEvent::query()
            ->when($since !== null, fn (Builder $q) => $q->where('blog_article_events.occurred_at', '>=', $since))
            ->where('blog_article_events.occurred_at', '<=', $until)
            ->when($articleId !== null, fn (Builder $q) => $q->where('blog_article_events.blog_article_id', $articleId))
            ->when($categoryId !== null, function (Builder $q) use ($categoryId) {
                $q->whereHas('article', fn (Builder $a) => $a->where('blog_category_id', $categoryId));
            });
    }

    /**
     * @return array{views: int, unique_readers: int, read_completes: int, completion_rate: float, avg_read_seconds: int, cta_clicks: int, ctr: float}
     */
    private function periodSummary(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): array
    {
        $base = $this->baseEventsQuery($since, $until, $categoryId, $articleId);

        $views = (clone $base)->where('event_type', BlogArticleEvent::EVENT_VIEW)->count();
        $uniqueReaders = (int) ((clone $base)
            ->where('event_type', BlogArticleEvent::EVENT_VIEW)
            ->selectRaw("COUNT(DISTINCT COALESCE(CASE WHEN user_id IS NOT NULL THEN CONCAT('u:', user_id) END, CASE WHEN visitor_token IS NOT NULL THEN CONCAT('v:', visitor_token) END, CONCAT('e:', id))) as cnt")
            ->value('cnt') ?? 0);

        $readCompletes = (clone $base)->where('event_type', BlogArticleEvent::EVENT_READ_COMPLETE)->count();
        $ctaClicks = (clone $base)->where('event_type', BlogArticleEvent::EVENT_CTA_CLICK)->count();

        $avgReadSeconds = (int) round((float) ((clone $base)
            ->whereIn('event_type', [BlogArticleEvent::EVENT_READ_PROGRESS, BlogArticleEvent::EVENT_READ_COMPLETE])
            ->whereNotNull('read_seconds')
            ->where('read_seconds', '>', 0)
            ->avg('read_seconds') ?? 0));

        $completionRate = $views > 0
            ? round(min(100, ($readCompletes / $views) * 100), 1)
            : 0.0;

        $ctr = $views > 0
            ? round(($ctaClicks / $views) * 100, 1)
            : 0.0;

        return [
            'views' => $views,
            'unique_readers' => $uniqueReaders,
            'read_completes' => $readCompletes,
            'completion_rate' => $completionRate,
            'avg_read_seconds' => $avgReadSeconds,
            'cta_clicks' => $ctaClicks,
            'ctr' => $ctr,
        ];
    }

    private function deltaPct(int $current, int $previous): ?float
    {
        if ($previous === 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    private function countReactions(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): int
    {
        return BlogArticleReaction::query()
            ->when($since !== null, fn (Builder $q) => $q->where('created_at', '>=', $since))
            ->where('created_at', '<=', $until)
            ->when($articleId !== null, fn (Builder $q) => $q->where('blog_article_id', $articleId))
            ->when($categoryId !== null, fn (Builder $q) => $q->whereHas('article', fn (Builder $a) => $a->where('blog_category_id', $categoryId)))
            ->count();
    }

    private function countComments(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): int
    {
        return BlogComment::query()
            ->when($since !== null, fn (Builder $q) => $q->where('created_at', '>=', $since))
            ->where('created_at', '<=', $until)
            ->when($articleId !== null, fn (Builder $q) => $q->where('blog_article_id', $articleId))
            ->when($categoryId !== null, fn (Builder $q) => $q->whereHas('article', fn (Builder $a) => $a->where('blog_category_id', $categoryId)))
            ->count();
    }

    private function countNewsletterSubscribers(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): int
    {
        return NewsletterSubscriber::query()
            ->when($since !== null, fn (Builder $q) => $q->where('subscribed_at', '>=', $since))
            ->where('subscribed_at', '<=', $until)
            ->when($articleId !== null, fn (Builder $q) => $q->where('blog_article_id', $articleId))
            ->when($categoryId !== null, fn (Builder $q) => $q->whereHas('article', fn (Builder $a) => $a->where('blog_category_id', $categoryId)))
            ->count();
    }

    /**
     * Serie diaria para gráfica.
     *
     * @return list<array{date: string, label: string, views: int, unique_readers: int, read_completes: int, cta_clicks: int}>
     */
    private function dailySeries(string $range, ?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): array
    {
        $tz = config('app.timezone', 'America/Mexico_City');
        $endDay = $until->copy()->timezone($tz)->startOfDay();

        if ($since !== null) {
            $startDay = $since->copy()->timezone($tz)->startOfDay();
        } else {
            $earliest = $this->baseEventsQuery(null, $until, $categoryId, $articleId)->min('occurred_at');
            $startDay = $earliest
                ? Carbon::parse($earliest)->timezone($tz)->startOfDay()
                : $endDay->copy()->subDays(29);

            $minAllowed = $endDay->copy()->subDays(89);
            if ($startDay->lt($minAllowed)) {
                $startDay = $minAllowed;
            }
        }

        $events = $this->baseEventsQuery($startDay->copy()->utc(), $until, $categoryId, $articleId)
            ->whereIn('event_type', [
                BlogArticleEvent::EVENT_VIEW,
                BlogArticleEvent::EVENT_READ_COMPLETE,
                BlogArticleEvent::EVENT_CTA_CLICK,
            ])
            ->get(['event_type', 'user_id', 'visitor_token', 'id', 'occurred_at']);

        $buckets = [];
        $cursor = $startDay->copy();
        while ($cursor->lte($endDay)) {
            $key = $cursor->format('Y-m-d');
            $buckets[$key] = [
                'date' => $key,
                'label' => $cursor->copy()->locale('es')->isoFormat('D MMM'),
                'views' => 0,
                'unique_readers' => 0,
                'read_completes' => 0,
                'cta_clicks' => 0,
                '_readers' => [],
            ];
            $cursor->addDay();
        }

        foreach ($events as $event) {
            $dayKey = $event->occurred_at->copy()->timezone($tz)->format('Y-m-d');
            if (! isset($buckets[$dayKey])) {
                continue;
            }

            if ($event->event_type === BlogArticleEvent::EVENT_VIEW) {
                $buckets[$dayKey]['views']++;
                $readerKey = $event->user_id !== null
                    ? 'u:'.$event->user_id
                    : ($event->visitor_token !== null ? 'v:'.$event->visitor_token : 'e:'.$event->id);
                $buckets[$dayKey]['_readers'][$readerKey] = true;
            } elseif ($event->event_type === BlogArticleEvent::EVENT_READ_COMPLETE) {
                $buckets[$dayKey]['read_completes']++;
            } elseif ($event->event_type === BlogArticleEvent::EVENT_CTA_CLICK) {
                $buckets[$dayKey]['cta_clicks']++;
            }
        }

        $series = [];
        foreach ($buckets as $bucket) {
            $series[] = [
                'date' => $bucket['date'],
                'label' => $bucket['label'],
                'views' => $bucket['views'],
                'unique_readers' => count($bucket['_readers']),
                'read_completes' => $bucket['read_completes'],
                'cta_clicks' => $bucket['cta_clicks'],
            ];
        }

        return $series;
    }

    /**
     * Rendimiento agregado por artículo.
     *
     * @return list<array<string, mixed>>
     */
    private function articlePerformance(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId, ?int $limit): array
    {
        $rows = $this->baseEventsQuery($since, $until, $categoryId, $articleId)
            ->select([
                'blog_article_id',
                DB::raw("SUM(CASE WHEN event_type = 'view' THEN 1 ELSE 0 END) as views"),
                DB::raw("COUNT(DISTINCT CASE WHEN event_type = 'view' THEN COALESCE(CASE WHEN user_id IS NOT NULL THEN CONCAT('u:', user_id) END, CASE WHEN visitor_token IS NOT NULL THEN CONCAT('v:', visitor_token) END, CONCAT('e:', id)) END) as unique_readers"),
                DB::raw("SUM(CASE WHEN event_type = 'read_complete' THEN 1 ELSE 0 END) as read_completes"),
                DB::raw("SUM(CASE WHEN event_type = 'cta_click' THEN 1 ELSE 0 END) as cta_clicks"),
                DB::raw("AVG(CASE WHEN event_type IN ('read_progress', 'read_complete') AND read_seconds > 0 THEN read_seconds END) as avg_read_seconds"),
            ])
            ->groupBy('blog_article_id')
            ->orderByDesc('views')
            ->orderByDesc('cta_clicks')
            ->when($limit !== null, fn (Builder $q) => $q->limit($limit))
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $articleIds = $rows->pluck('blog_article_id')->all();

        $articles = BlogArticle::query()
            ->whereIn('id', $articleIds)
            ->with('category:id,name')
            ->get(['id', 'title', 'slug', 'blog_category_id'])
            ->keyBy('id');

        $reactionsByArticle = BlogArticleReaction::query()
            ->whereIn('blog_article_id', $articleIds)
            ->when($since !== null, fn (Builder $q) => $q->where('created_at', '>=', $since))
            ->where('created_at', '<=', $until)
            ->select(['blog_article_id', DB::raw('COUNT(*) as cnt')])
            ->groupBy('blog_article_id')
            ->pluck('cnt', 'blog_article_id');

        $commentsByArticle = BlogComment::query()
            ->whereIn('blog_article_id', $articleIds)
            ->when($since !== null, fn (Builder $q) => $q->where('created_at', '>=', $since))
            ->where('created_at', '<=', $until)
            ->select(['blog_article_id', DB::raw('COUNT(*) as cnt')])
            ->groupBy('blog_article_id')
            ->pluck('cnt', 'blog_article_id');

        return $rows->map(function ($row) use ($articles, $reactionsByArticle, $commentsByArticle) {
            /** @var BlogArticle|null $article */
            $article = $articles->get($row->blog_article_id);
            $views = (int) $row->views;
            $readCompletes = (int) $row->read_completes;
            $ctaClicks = (int) $row->cta_clicks;

            return [
                'id' => (int) $row->blog_article_id,
                'title' => $article?->title ?? 'Artículo eliminado',
                'slug' => $article?->slug,
                'category_name' => $article?->category?->name,
                'views' => $views,
                'unique_readers' => (int) $row->unique_readers,
                'read_completes' => $readCompletes,
                'completion_rate' => $views > 0 ? round(min(100, ($readCompletes / $views) * 100), 1) : 0.0,
                'avg_read_seconds' => (int) round((float) ($row->avg_read_seconds ?? 0)),
                'cta_clicks' => $ctaClicks,
                'ctr' => $views > 0 ? round(($ctaClicks / $views) * 100, 1) : 0.0,
                'reactions_count' => (int) ($reactionsByArticle->get($row->blog_article_id) ?? 0),
                'comments_count' => (int) ($commentsByArticle->get($row->blog_article_id) ?? 0),
                'edit_url' => $article ? route('admin.blog.articles.edit', $article) : null,
                'public_url' => $article?->slug ? route('blog.show', $article->slug) : null,
            ];
        })->values()->all();
    }

    /**
     * Desglose por fuente de tráfico (sobre vistas).
     *
     * @return list<array{source: string, label: string, views: int, percentage: float}>
     */
    private function sourceBreakdown(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): array
    {
        $rows = $this->baseEventsQuery($since, $until, $categoryId, $articleId)
            ->where('event_type', BlogArticleEvent::EVENT_VIEW)
            ->select(['source', DB::raw('COUNT(*) as views')])
            ->groupBy('source')
            ->orderByDesc('views')
            ->get();

        $total = (int) $rows->sum('views');

        return $rows->map(function ($row) use ($total) {
            $source = (string) ($row->source ?: BlogArticleEvent::SOURCE_DIRECT);
            $views = (int) $row->views;

            return [
                'source' => $source,
                'label' => BlogArticleEvent::SOURCES[$source] ?? $source,
                'views' => $views,
                'percentage' => $total > 0 ? round(($views / $total) * 100, 1) : 0.0,
            ];
        })->values()->all();
    }

    /**
     * Desglose por tipo de dispositivo (sobre vistas).
     *
     * @return list<array{device: string, label: string, views: int, percentage: float}>
     */
    private function deviceBreakdown(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId): array
    {
        $rows = $this->baseEventsQuery($since, $until, $categoryId, $articleId)
            ->where('event_type', BlogArticleEvent::EVENT_VIEW)
            ->select([DB::raw("COALESCE(device_type, 'desktop') as device_type"), DB::raw('COUNT(*) as views')])
            ->groupBy('device_type')
            ->orderByDesc('views')
            ->get();

        $total = (int) $rows->sum('views');

        return $rows->map(function ($row) use ($total) {
            $device = (string) ($row->device_type ?: BlogArticleEvent::DEVICE_DESKTOP);
            $views = (int) $row->views;

            return [
                'device' => $device,
                'label' => BlogArticleEvent::DEVICES[$device] ?? $device,
                'views' => $views,
                'percentage' => $total > 0 ? round(($views / $total) * 100, 1) : 0.0,
            ];
        })->values()->all();
    }

    /**
     * Top CTAs por clics.
     *
     * @return list<array<string, mixed>>
     */
    private function topCtas(?Carbon $since, Carbon $until, ?int $categoryId, ?int $articleId, int $limit): array
    {
        $totalClicks = $this->baseEventsQuery($since, $until, $categoryId, $articleId)
            ->where('event_type', BlogArticleEvent::EVENT_CTA_CLICK)
            ->count();

        if ($totalClicks === 0) {
            return [];
        }

        $rows = $this->baseEventsQuery($since, $until, $categoryId, $articleId)
            ->where('event_type', BlogArticleEvent::EVENT_CTA_CLICK)
            ->select([
                DB::raw("COALESCE(NULLIF(cta_label, ''), 'CTA sin etiqueta') as cta_label"),
                DB::raw("COALESCE(NULLIF(cta_position, ''), 'block_cta') as cta_position"),
                'cta_destination',
                DB::raw('COUNT(*) as clicks'),
            ])
            ->groupBy('cta_label', 'cta_position', 'cta_destination')
            ->orderByDesc('clicks')
            ->limit($limit)
            ->get();

        return $rows->map(function ($row) use ($totalClicks) {
            $position = (string) $row->cta_position;
            $clicks = (int) $row->clicks;

            return [
                'cta_label' => (string) $row->cta_label,
                'cta_position' => $position,
                'cta_position_label' => BlogArticleEvent::CTA_POSITIONS[$position] ?? $position,
                'cta_destination' => $row->cta_destination ? (string) $row->cta_destination : null,
                'clicks' => $clicks,
                'percentage' => $totalClicks > 0 ? round(($clicks / $totalClicks) * 100, 1) : 0.0,
            ];
        })->values()->all();
    }
}
