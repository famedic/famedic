<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Enums\BlogArticleStatus;
use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogArticleEvent;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogComment;
use App\Models\BlogSearchLog;
use App\Models\NewsletterEmailTemplate;
use App\Models\NewsletterSubscriber;
use App\Services\Blog\BlogAnalyticsService;
use App\Support\Blog\BlogAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resumen / Dashboard principal de Educación en Salud.
 *
 * Punto de entrada de /admin/blog: KPIs reales, tendencia de 7 días,
 * alertas editoriales y accesos agrupados. Los escritores sólo ven las
 * métricas de sus propios artículos y las secciones que pueden abrir.
 */
class BlogDashboardController extends Controller
{
    public function __construct(
        private readonly BlogAnalyticsService $analytics,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorize('viewAny', BlogArticle::class);

        $user = $request->user();
        $manageAll = BlogAccess::canManageAll($user);
        $manageCategories = BlogAccess::canManageCategories($user);
        $administratorId = $user->administrator?->id;

        // Alcance del usuario: el escritor sólo ve los artículos de su perfil de autor.
        $scopedArticles = fn (): Builder => BlogArticle::query()
            ->when(! $manageAll, fn (Builder $query) => $query->whereHas(
                'author',
                fn (Builder $q) => $q->where('administrator_id', $administratorId)
            ));

        $articles = [
            'total' => $scopedArticles()->count(),
            'published' => $scopedArticles()->publiclyVisible()->count(),
            'scheduled' => $scopedArticles()
                ->where('status', BlogArticleStatus::Published->value)
                ->where('published_at', '>', now())
                ->count(),
            'draft' => $scopedArticles()->where('status', BlogArticleStatus::Draft->value)->count(),
        ];

        $views = $manageAll
            ? $this->globalViews()
            : $this->scopedViews($scopedArticles()->pluck('id')->all());

        $pendingComments = $manageAll
            ? BlogComment::query()->where('status', BlogComment::STATUS_PENDING)->count()
            : null;

        $subscribers = null;
        if ($manageAll) {
            $active = NewsletterSubscriber::query()->where('status', NewsletterSubscriber::STATUS_ACTIVE);
            $subscribers = [
                'active' => (clone $active)->count(),
                'registered' => (clone $active)->registered()->count(),
                'visitors' => (clone $active)->visitors()->count(),
                'new_this_month' => (clone $active)->where('subscribed_at', '>=', now()->startOfMonth())->count(),
                'total' => NewsletterSubscriber::query()->count(),
            ];
        }

        $trend = $manageAll
            ? $this->analytics->dashboard('7d')['daily']
            : $this->scopedDailySeries($scopedArticles()->pluck('id')->all());

        $attention = $this->attention($scopedArticles, $manageAll, $pendingComments, $subscribers);

        $groups = $this->groups(
            $manageAll,
            $manageCategories,
            $articles['total'],
            $pendingComments,
            $subscribers,
        );

        return Inertia::render('Admin/Blog/Dashboard', [
            'articles' => $articles,
            'views' => $views,
            'pendingComments' => $pendingComments,
            'subscribers' => $subscribers,
            'trend' => $trend,
            'attention' => $attention,
            'groups' => $groups,
            'publicUrl' => route('blog.index'),
            'capabilities' => [
                'create' => $user->can('create', BlogArticle::class),
                'manageAll' => $manageAll,
                'manageCategories' => $manageCategories,
            ],
        ]);
    }

    /**
     * @return array{value: int, previous: int, delta_pct: float|null, unique_readers: int}
     */
    private function globalViews(): array
    {
        $data = $this->analytics->dashboard('30d')['kpis'];

        $until = now();
        $since = $until->copy()->subDays(30)->startOfDay();
        $previous = BlogArticleEvent::query()
            ->where('event_type', BlogArticleEvent::EVENT_VIEW)
            ->where('occurred_at', '>=', $since->copy()->subDays(30))
            ->where('occurred_at', '<=', $since->copy()->subSecond())
            ->count();

        return [
            'value' => (int) $data['views'],
            'previous' => $previous,
            'delta_pct' => $data['views_delta_pct'] !== null ? (float) $data['views_delta_pct'] : null,
            'unique_readers' => (int) $data['unique_readers'],
        ];
    }

    /**
     * Vistas de los últimos 30 días para un subconjunto de artículos (escritores).
     *
     * @param  list<int>  $articleIds
     * @return array{value: int, previous: int, delta_pct: float|null, unique_readers: int}
     */
    private function scopedViews(array $articleIds): array
    {
        $until = now();
        $since = $until->copy()->subDays(30)->startOfDay();
        $prevUntil = $since->copy()->subSecond();
        $prevSince = $since->copy()->subDays(30);

        $count = fn (Carbon $from, Carbon $to): int => $articleIds === [] ? 0 : BlogArticleEvent::query()
            ->whereIn('blog_article_id', $articleIds)
            ->where('event_type', BlogArticleEvent::EVENT_VIEW)
            ->whereBetween('occurred_at', [$from, $to])
            ->count();

        $current = $count($since, $until);
        $previous = $count($prevSince, $prevUntil);

        $readers = $articleIds === [] ? 0 : (int) (BlogArticleEvent::query()
            ->whereIn('blog_article_id', $articleIds)
            ->where('event_type', BlogArticleEvent::EVENT_VIEW)
            ->whereBetween('occurred_at', [$since, $until])
            ->selectRaw("COUNT(DISTINCT COALESCE(CASE WHEN user_id IS NOT NULL THEN CONCAT('u:', user_id) END, CASE WHEN visitor_token IS NOT NULL THEN CONCAT('v:', visitor_token) END, CONCAT('e:', id))) as cnt")
            ->value('cnt') ?? 0);

        return [
            'value' => $current,
            'previous' => $previous,
            'delta_pct' => $this->deltaPct($current, $previous),
            'unique_readers' => $readers,
        ];
    }

    /**
     * Serie diaria de 7 días para un subconjunto de artículos (escritores).
     *
     * @param  list<int>  $articleIds
     * @return list<array<string, mixed>>
     */
    private function scopedDailySeries(array $articleIds): array
    {
        $tz = config('app.timezone', 'America/Mexico_City');
        $until = now();
        $endDay = $until->copy()->timezone($tz)->startOfDay();
        $startDay = $until->copy()->subDays(7)->startOfDay()->timezone($tz)->startOfDay();

        $buckets = [];
        $cursor = $startDay->copy();
        while ($cursor->lte($endDay)) {
            $buckets[$cursor->format('Y-m-d')] = [
                'date' => $cursor->format('Y-m-d'),
                'label' => $cursor->copy()->locale('es')->isoFormat('D MMM'),
                'views' => 0,
                'cta_clicks' => 0,
            ];
            $cursor->addDay();
        }

        if ($articleIds !== []) {
            $events = BlogArticleEvent::query()
                ->whereIn('blog_article_id', $articleIds)
                ->whereIn('event_type', [BlogArticleEvent::EVENT_VIEW, BlogArticleEvent::EVENT_CTA_CLICK])
                ->where('occurred_at', '>=', $until->copy()->subDays(7)->startOfDay())
                ->where('occurred_at', '<=', $until)
                ->get(['event_type', 'occurred_at']);

            foreach ($events as $event) {
                $key = $event->occurred_at->copy()->timezone($tz)->format('Y-m-d');
                if (! isset($buckets[$key])) {
                    continue;
                }
                if ($event->event_type === BlogArticleEvent::EVENT_VIEW) {
                    $buckets[$key]['views']++;
                } else {
                    $buckets[$key]['cta_clicks']++;
                }
            }
        }

        return array_values($buckets);
    }

    private function deltaPct(int $current, int $previous): float
    {
        if ($previous === 0) {
            return $current > 0 ? 100.0 : 0.0;
        }

        return round((($current - $previous) / $previous) * 100, 1);
    }

    /**
     * Alertas rápidas de atención editorial.
     *
     * @return list<array<string, mixed>>
     */
    private function attention(callable $scopedArticles, bool $manageAll, ?int $pendingComments, ?array $subscribers): array
    {
        $items = [];

        if ($manageAll && $pendingComments > 0) {
            $items[] = [
                'key' => 'pending_comments',
                'tone' => 'warning',
                'title' => $pendingComments === 1
                    ? '1 comentario pendiente de aprobar'
                    : $pendingComments.' comentarios pendientes de aprobar',
                'description' => 'Revísalos en la bandeja de moderación.',
                'href' => route('admin.blog.comments.index', ['status' => 'pending']),
                'action' => 'Moderar',
            ];
        }

        $noCover = $scopedArticles()
            ->publiclyVisible()
            ->whereNull('cover_media_id')
            ->count();

        if ($noCover > 0) {
            $items[] = [
                'key' => 'no_cover',
                'tone' => 'warning',
                'title' => $noCover === 1
                    ? '1 artículo publicado sin imagen de portada'
                    : $noCover.' artículos publicados sin imagen de portada',
                'description' => 'Una portada mejora cómo se ve el artículo en el home y al compartirlo.',
                'href' => route('admin.blog.articles.index', ['feature' => 'no_cover', 'status' => 'live']),
                'action' => 'Ver artículos',
            ];
        }

        $drafts = $scopedArticles()->where('status', BlogArticleStatus::Draft->value)->count();
        if ($drafts > 0) {
            $items[] = [
                'key' => 'drafts',
                'tone' => 'neutral',
                'title' => $drafts === 1 ? '1 borrador en proceso' : $drafts.' borradores en proceso',
                'description' => 'Artículos que todavía no se han publicado.',
                'href' => route('admin.blog.articles.index', ['status' => 'draft']),
                'action' => 'Ver borradores',
            ];
        }

        if ($manageAll) {
            $zeroResults = BlogSearchLog::query()
                ->where('created_at', '>=', now()->subDays(30))
                ->where('results_count', 0)
                ->whereNull('clicked_article_id')
                ->select([
                    'normalized_query',
                    DB::raw('MAX(query) as display_query'),
                    DB::raw('COUNT(*) as searches_count'),
                    DB::raw('MAX(created_at) as last_searched_at'),
                ])
                ->groupBy('normalized_query')
                ->orderByDesc('searches_count')
                ->orderByDesc('last_searched_at')
                ->limit(2)
                ->get();

            if ($zeroResults->isNotEmpty()) {
                $terms = $zeroResults
                    ->map(fn ($row) => '“'.trim((string) $row->display_query).'” ('.$row->searches_count.')')
                    ->implode(', ');

                $items[] = [
                    'key' => 'zero_results',
                    'tone' => 'info',
                    'title' => 'Búsquedas recientes sin resultados',
                    'description' => $terms.'. Pueden ser temas para nuevos artículos.',
                    'href' => route('admin.blog.search-analytics.index'),
                    'action' => 'Ver búsquedas',
                ];
            }
        }

        $lastUpdated = $scopedArticles()->orderByDesc('updated_at')->orderByDesc('id')->first(['id', 'title', 'updated_at']);

        if ($manageAll && $subscribers !== null) {
            $items[] = [
                'key' => 'newsletter',
                'tone' => 'neutral',
                'title' => 'Boletín: '.$subscribers['active'].' '.($subscribers['active'] === 1 ? 'suscriptor activo' : 'suscriptores activos'),
                'description' => $subscribers['new_this_month'].' nuevos este mes · '.$subscribers['registered'].' usuarios Famedic · '.$subscribers['visitors'].' visitantes.',
                'href' => route('admin.blog.subscribers.index'),
                'action' => 'Ver suscriptores',
            ];
        }

        if ($lastUpdated) {
            $items[] = [
                'key' => 'last_updated',
                'tone' => 'neutral',
                'title' => 'Último artículo actualizado',
                'description' => ($lastUpdated->title ?: 'Sin título').' · '.$lastUpdated->updated_at?->copy()->locale('es')->diffForHumans(),
                'href' => route('admin.blog.articles.edit', $lastUpdated),
                'action' => 'Abrir',
            ];
        }

        return $items;
    }

    /**
     * Tarjetas de navegación agrupadas en 3 bloques.
     *
     * @return list<array<string, mixed>>
     */
    private function groups(bool $manageAll, bool $manageCategories, int $articlesTotal, ?int $pendingComments, ?array $subscribers): array
    {
        $content = [
            [
                'key' => 'articles',
                'label' => 'Artículos',
                'description' => $manageAll ? 'Crea, edita y publica artículos.' : 'Crea y edita tus artículos.',
                'href' => route('admin.blog.articles.index'),
                'count' => $articlesTotal,
                'count_label' => $articlesTotal === 1 ? 'artículo' : 'artículos',
            ],
        ];

        if ($manageAll) {
            $content[] = [
                'key' => 'home',
                'label' => 'Home / Banners',
                'description' => 'Edita el home público, banners y recomendados.',
                'href' => route('admin.blog.home.edit'),
                'count' => null,
                'count_label' => null,
            ];
        }

        if ($manageCategories) {
            $categories = BlogCategory::query()->count();
            $content[] = [
                'key' => 'categories',
                'label' => 'Temas / Categorías',
                'description' => 'Organiza los artículos por tema.',
                'href' => route('admin.blog.categories.index'),
                'count' => $categories,
                'count_label' => $categories === 1 ? 'tema' : 'temas',
            ];
        }

        if ($manageAll) {
            $authors = BlogAuthorProfile::query()->count();
            $content[] = [
                'key' => 'authors',
                'label' => 'Escritores',
                'description' => 'Perfiles públicos de quienes escriben.',
                'href' => route('admin.blog.authors.index'),
                'count' => $authors,
                'count_label' => $authors === 1 ? 'escritor' : 'escritores',
            ];
        } else {
            $content[] = [
                'key' => 'profile',
                'label' => 'Mi perfil público',
                'description' => 'Tu nombre, foto y biografía de autor.',
                'href' => route('admin.blog.profile'),
                'count' => null,
                'count_label' => null,
            ];
        }

        $groups = [
            [
                'key' => 'content',
                'label' => 'Contenido editorial',
                'items' => $content,
            ],
        ];

        if ($manageAll) {
            $templates = NewsletterEmailTemplate::query()->count();
            $activeTemplates = NewsletterEmailTemplate::query()->where('is_active', true)->count();

            $groups[] = [
                'key' => 'community',
                'label' => 'Comunidad y Boletín',
                'items' => [
                    [
                        'key' => 'comments',
                        'label' => 'Comentarios',
                        'description' => 'Modera comentarios y configura reacciones.',
                        'href' => ($pendingComments ?? 0) > 0
                            ? route('admin.blog.comments.index', ['status' => 'pending'])
                            : route('admin.blog.comments.index'),
                        'count' => $pendingComments ?? 0,
                        'count_label' => ($pendingComments ?? 0) === 1 ? 'pendiente' : 'pendientes',
                        'badge' => ($pendingComments ?? 0) > 0,
                    ],
                    [
                        'key' => 'subscribers',
                        'label' => 'Suscriptores',
                        'description' => 'Consulta y exporta el boletín.',
                        'href' => route('admin.blog.subscribers.index'),
                        'count' => $subscribers['active'] ?? 0,
                        'count_label' => ($subscribers['active'] ?? 0) === 1 ? 'activo' : 'activos',
                    ],
                    [
                        'key' => 'newsletter-emails',
                        'label' => 'Correos / Temporadas',
                        'description' => 'Plantillas de correo del boletín.',
                        'href' => route('admin.blog.newsletter-emails.index'),
                        'count' => $templates,
                        'count_label' => $activeTemplates.' '.($activeTemplates === 1 ? 'activa' : 'activas'),
                    ],
                ],
            ];

            $searches = BlogSearchLog::query()->where('created_at', '>=', now()->subDays(30))->count();

            $groups[] = [
                'key' => 'analytics',
                'label' => 'Analítica e Insights',
                'items' => [
                    [
                        'key' => 'analytics',
                        'label' => 'Rendimiento de artículos',
                        'description' => 'Vistas, lecturas, clics en CTA y fuentes.',
                        'href' => route('admin.blog.analytics.index'),
                        'count' => null,
                        'count_label' => null,
                    ],
                    [
                        'key' => 'search-analytics',
                        'label' => 'Analítica de búsquedas',
                        'description' => 'Qué buscan los lectores y qué no encuentran.',
                        'href' => route('admin.blog.search-analytics.index'),
                        'count' => $searches,
                        'count_label' => $searches === 1 ? 'búsqueda en 30 días' : 'búsquedas en 30 días',
                    ],
                ],
            ];
        }

        return $groups;
    }
}
