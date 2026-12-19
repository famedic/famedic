<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogCategory;
use App\Services\Blog\BlogAnalyticsService;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Panel de analítica interna de Educación en Salud:
 * vistas, lectores únicos, lectura completada, clics en CTA, CTR, fuentes y exportación CSV.
 */
class BlogAnalyticsController extends Controller
{
    public function __construct(
        private readonly BlogAnalyticsService $analytics,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $range = $this->analytics->normalizeRange($request->query('range'));
        $categoryId = $request->filled('category_id') ? (int) $request->query('category_id') : null;
        $articleId = $request->filled('article_id') ? (int) $request->query('article_id') : null;

        $data = $this->analytics->dashboard($range, $categoryId, $articleId);

        $categories = BlogCategory::query()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (BlogCategory $cat) => ['id' => $cat->id, 'name' => $cat->name])
            ->values()
            ->all();

        return Inertia::render('Admin/Blog/Analytics/Index', [
            'filters' => [
                'range' => $range,
                'category_id' => $categoryId ? (string) $categoryId : '',
                'article_id' => $articleId ? (string) $articleId : '',
            ],
            'rangeOptions' => [
                ['value' => '7d', 'label' => '7 días'],
                ['value' => '30d', 'label' => '30 días'],
                ['value' => '90d', 'label' => '90 días'],
                ['value' => 'all', 'label' => 'Todo'],
            ],
            'categories' => $categories,
            'kpis' => $data['kpis'],
            'daily' => $data['daily'],
            'topArticles' => $data['top_articles'],
            'sources' => $data['sources'],
            'devices' => $data['devices'],
            'topCtas' => $data['top_ctas'],
            'capabilities' => [
                'manageAll' => true,
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $range = $this->analytics->normalizeRange($request->query('range'));
        $categoryId = $request->filled('category_id') ? (int) $request->query('category_id') : null;
        $articleId = $request->filled('article_id') ? (int) $request->query('article_id') : null;

        $rows = $this->analytics->exportArticleRows($range, $categoryId, $articleId);
        $filename = 'analitica-blog-'.$range.'-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Artículo',
                'Categoría',
                'Vistas',
                'Lectores únicos',
                'Lecturas completadas',
                'Tasa de lectura (%)',
                'Tiempo promedio (seg)',
                'Clics en CTA',
                'CTR (%)',
                'Reacciones',
                'Comentarios',
                'URL pública',
            ]);

            foreach ($rows as $row) {
                fputcsv($out, array_map(fn ($value) => $this->safeCell($value), [
                    $row['title'],
                    $row['category_name'] ?? 'Sin categoría',
                    $row['views'],
                    $row['unique_readers'],
                    $row['read_completes'],
                    $row['completion_rate'],
                    $row['avg_read_seconds'],
                    $row['cta_clicks'],
                    $row['ctr'],
                    $row['reactions_count'],
                    $row['comments_count'],
                    $row['public_url'] ?? '',
                ]));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCell(mixed $value): string
    {
        $str = (string) ($value ?? '');

        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }
}
