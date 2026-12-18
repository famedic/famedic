<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogSearchLog;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Analítica de búsquedas de Educación en Salud:
 * muestra términos más frecuentes, clics directos desde sugerencias y brechas
 * de contenido (búsquedas sin resultados) con enlace directo para crear artículos.
 */
class BlogSearchAnalyticsController extends Controller
{
    private const ALLOWED_DAYS = [7, 30, 90];

    public function index(Request $request): Response
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $days = (int) $request->query('days', 30);
        if (! in_array($days, self::ALLOWED_DAYS, true)) {
            $days = 30;
        }

        $since = now()->subDays($days);
        $baseQuery = BlogSearchLog::query()->where('created_at', '>=', $since);

        $totalSearches = (clone $baseQuery)->count();
        $uniqueTerms = (clone $baseQuery)->distinct('normalized_query')->count('normalized_query');
        $zeroResultCount = (clone $baseQuery)
            ->where('results_count', 0)
            ->whereNull('clicked_article_id')
            ->count();
        $directClicks = (clone $baseQuery)
            ->whereNotNull('clicked_article_id')
            ->count();

        $zeroResultRate = $totalSearches > 0
            ? round(($zeroResultCount / $totalSearches) * 100, 1)
            : 0.0;

        $tz = config('app.timezone');
        $formatDate = static function ($value) use ($tz): ?string {
            if (! $value) {
                return null;
            }

            return Carbon::parse($value)->timezone($tz)->locale('es')->isoFormat('D MMM YYYY, HH:mm');
        };

        $topQueries = (clone $baseQuery)
            ->select([
                'normalized_query',
                DB::raw('MAX(query) as display_query'),
                DB::raw('COUNT(*) as searches_count'),
                DB::raw('AVG(results_count) as avg_results'),
                DB::raw('SUM(CASE WHEN clicked_article_id IS NOT NULL THEN 1 ELSE 0 END) as clicks_count'),
                DB::raw('MAX(created_at) as last_searched_at'),
            ])
            ->groupBy('normalized_query')
            ->orderByDesc('searches_count')
            ->orderByDesc('last_searched_at')
            ->limit(25)
            ->get()
            ->map(fn ($row) => [
                'normalized_query' => (string) $row->normalized_query,
                'query' => (string) $row->display_query,
                'searches_count' => (int) $row->searches_count,
                'avg_results' => round((float) $row->avg_results, 1),
                'clicks_count' => (int) $row->clicks_count,
                'last_searched_label' => $formatDate($row->last_searched_at),
            ])
            ->values()
            ->all();

        $zeroResultQueries = (clone $baseQuery)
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
            ->limit(25)
            ->get()
            ->map(function ($row) use ($formatDate) {
                $display = trim((string) $row->display_query);

                return [
                    'normalized_query' => (string) $row->normalized_query,
                    'query' => $display,
                    'searches_count' => (int) $row->searches_count,
                    'last_searched_label' => $formatDate($row->last_searched_at),
                    'create_article_url' => route('admin.blog.articles.create', [
                        'title' => Str::ucfirst($display),
                    ]),
                ];
            })
            ->values()
            ->all();

        return Inertia::render('Admin/Blog/SearchAnalytics/Index', [
            'days' => $days,
            'dayOptions' => [
                ['value' => 7, 'label' => 'Últimos 7 días'],
                ['value' => 30, 'label' => 'Últimos 30 días'],
                ['value' => 90, 'label' => 'Últimos 90 días'],
            ],
            'kpis' => [
                'total_searches' => $totalSearches,
                'unique_terms' => $uniqueTerms,
                'zero_result_count' => $zeroResultCount,
                'zero_result_rate' => $zeroResultRate,
                'direct_clicks' => $directClicks,
            ],
            'topQueries' => $topQueries,
            'zeroResultQueries' => $zeroResultQueries,
            'capabilities' => ['manageAll' => true],
        ]);
    }
}
