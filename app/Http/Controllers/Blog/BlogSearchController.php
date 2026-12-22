<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogSearchLog;
use App\Services\HealthEducationSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoints públicos del buscador inteligente de Educación en Salud:
 * - GET /educacion-en-salud/sugerencias
 * - POST /educacion-en-salud/busquedas/clic
 */
class BlogSearchController extends Controller
{
    public function __construct(
        private readonly HealthEducationSearchService $search,
    ) {}

    public function suggestions(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'topic' => ['nullable', 'string', 'max:120'],
        ]);

        return response()->json(
            $this->search->suggestions(
                $validated['q'] ?? '',
                $validated['topic'] ?? null,
            )
        );
    }

    public function trackClick(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query' => ['required', 'string', 'max:160'],
            'article_id' => ['required', 'integer', 'exists:blog_articles,id'],
            'topic_slug' => ['nullable', 'string', 'max:120'],
            'source' => ['nullable', 'in:'.BlogSearchLog::SOURCE_AUTOCOMPLETE.','.BlogSearchLog::SOURCE_MODAL],
            'results_count' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $article = BlogArticle::query()
            ->publiclyVisible()
            ->whereKey((int) $validated['article_id'])
            ->first();

        if (! $article) {
            return response()->json(['ok' => false], 404);
        }

        $this->search->logSearch(
            query: $validated['query'],
            resultsCount: max(1, (int) ($validated['results_count'] ?? 1)),
            topicSlug: $validated['topic_slug'] ?? null,
            source: $validated['source'] ?? BlogSearchLog::SOURCE_AUTOCOMPLETE,
            clickedArticleId: $article->id,
        );

        return response()->json(['ok' => true], 201);
    }
}
