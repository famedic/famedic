<?php

namespace App\Services;

use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\BlogSearchLog;
use App\Services\Blog\BlogContentRenderer;
use App\Services\Blog\BlogPresenter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Motor de búsqueda inteligente para Educación en Salud:
 * - Normalización sin acentos ni mayúsculas
 * - Expansión por diccionario de sinónimos y síntomas en español
 * - Búsqueda en título, extracto, contenido (bloques JSON), SEO y categoría
 * - Ordenamiento por relevancia y analítica de búsquedas
 */
class HealthEducationSearchService
{
    public function __construct(
        private readonly BlogContentRenderer $renderer,
        private readonly BlogPresenter $presenter,
    ) {}

    public function normalize(string $text): string
    {
        $ascii = Str::ascii(mb_strtolower($text, 'UTF-8'));
        $clean = preg_replace('/[^a-z0-9]+/u', ' ', $ascii) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $clean) ?? '');
    }

    /**
     * @return array{
     *     query: string,
     *     normalized: string,
     *     tokens: list<string>,
     *     synonym_terms: list<string>,
     *     synonym_normalized: list<string>,
     * }
     */
    public function expandQuery(string $query): array
    {
        $cleanQuery = trim(mb_substr($query, 0, 120));
        $normalized = $this->normalize($cleanQuery);
        $tokens = $normalized !== ''
            ? array_values(array_unique(array_filter(explode(' ', $normalized), fn (string $t) => mb_strlen($t) >= 2)))
            : [];

        $synonymDisplay = [];
        $synonymNormalized = [];

        if ($normalized !== '') {
            $dictionary = config('health_education_search.synonyms', []);

            foreach ($dictionary as $rawTrigger => $targets) {
                $trigger = $this->normalize((string) $rawTrigger);

                if ($trigger === '') {
                    continue;
                }

                $matchesTrigger = $normalized === $trigger
                    || preg_match('/(?:^|\s)'.preg_quote($trigger, '/').'(?:$|\s)/', $normalized) === 1
                    || in_array($trigger, $tokens, true);

                if (! $matchesTrigger) {
                    continue;
                }

                foreach ((array) $targets as $target) {
                    $display = trim((string) $target);
                    $normTarget = $this->normalize($display);

                    if ($normTarget === '' || $normTarget === $normalized) {
                        continue;
                    }

                    if (! isset($synonymNormalized[$normTarget])) {
                        $synonymNormalized[$normTarget] = $normTarget;
                        $synonymDisplay[$normTarget] = $display;
                    }
                }
            }
        }

        return [
            'query' => $cleanQuery,
            'normalized' => $normalized,
            'tokens' => $tokens,
            'synonym_terms' => array_values($synonymDisplay),
            'synonym_normalized' => array_values($synonymNormalized),
        ];
    }

    /**
     * Ejecuta la búsqueda completa sobre artículos públicos ordenados por relevancia.
     *
     * @return array{
     *     items: Collection<int, array{article: BlogArticle, score: int, matched_via_synonym: bool}>,
     *     synonym_terms: list<string>,
     *     normalized_query: string,
     * }
     */
    public function search(string $query, ?BlogCategory $topic = null): array
    {
        $expanded = $this->expandQuery($query);

        if ($expanded['normalized'] === '') {
            return [
                'items' => collect(),
                'synonym_terms' => [],
                'normalized_query' => '',
            ];
        }

        $articles = BlogArticle::query()
            ->publiclyVisible()
            ->when($topic, fn ($q) => $q->where('blog_category_id', $topic->id))
            ->with(['category', 'author', 'cover'])
            ->get();

        $scored = $articles
            ->map(function (BlogArticle $article) use ($expanded) {
                $evaluation = $this->scoreArticle($article, $expanded);

                if ($evaluation['score'] <= 0) {
                    return null;
                }

                return [
                    'article' => $article,
                    'score' => $evaluation['score'],
                    'matched_via_synonym' => $evaluation['matched_via_synonym'],
                ];
            })
            ->filter()
            ->sort(function (array $a, array $b) {
                if ($a['score'] !== $b['score']) {
                    return $b['score'] <=> $a['score'];
                }

                $dateA = $a['article']->published_at?->getTimestamp() ?? 0;
                $dateB = $b['article']->published_at?->getTimestamp() ?? 0;

                if ($dateA !== $dateB) {
                    return $dateB <=> $dateA;
                }

                return $b['article']->id <=> $a['article']->id;
            })
            ->values();

        return [
            'items' => $scored,
            'synonym_terms' => $expanded['synonym_terms'],
            'normalized_query' => $expanded['normalized'],
        ];
    }

    /**
     * @return array{
     *     paginator: LengthAwarePaginator,
     *     synonym_terms: list<string>,
     *     total_matches: int,
     *     normalized_query: string,
     * }
     */
    public function paginateSearch(string $query, ?BlogCategory $topic, Request $request, int $perPage = 9): array
    {
        $result = $this->search($query, $topic);
        $items = $result['items'];
        $total = $items->count();
        $page = max(1, $request->integer('page', 1));
        $slice = $items->forPage($page, $perPage)->map(fn (array $row) => $row['article'])->values();

        $paginator = (new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => $request->url()]
        ))->withQueryString();

        return [
            'paginator' => $paginator,
            'synonym_terms' => $result['synonym_terms'],
            'total_matches' => $total,
            'normalized_query' => $result['normalized_query'],
        ];
    }

    /**
     * Payload ligero para el autocompletado y modal Ctrl+K.
     */
    public function suggestions(?string $query, ?string $topicSlug = null): array
    {
        $cleanQuery = trim(mb_substr((string) ($query ?? ''), 0, 120));
        $expanded = $this->expandQuery($cleanQuery);
        $topic = $topicSlug
            ? BlogCategory::query()->active()->where('slug', trim($topicSlug))->first()
            : null;

        $popularQueries = $this->popularQueries((int) config('health_education_search.popular_queries_limit', 5));
        $topicsLimit = (int) config('health_education_search.suggestions_topics_limit', 4);
        $articlesLimit = (int) config('health_education_search.suggestions_articles_limit', 5);

        if ($expanded['normalized'] === '') {
            $popularTopics = BlogCategory::query()
                ->active()
                ->withCount(['articles as public_articles_count' => fn ($q) => $q->publiclyVisible()])
                ->orderByDesc('public_articles_count')
                ->orderBy('sort_order')
                ->orderBy('name')
                ->limit($topicsLimit)
                ->get()
                ->map(fn (BlogCategory $cat) => [
                    'name' => $cat->name,
                    'slug' => $cat->slug,
                    'articles_count' => (int) $cat->public_articles_count,
                    'url' => route('blog.category', $cat->slug),
                ])
                ->all();

            return [
                'query' => '',
                'normalized_query' => '',
                'synonym_terms' => [],
                'topics' => $popularTopics,
                'articles' => [],
                'popular_queries' => $popularQueries,
                'total_matches' => 0,
            ];
        }

        $searchResult = $this->search($cleanQuery, $topic);
        $matchedTopics = $this->matchingTopics($expanded, $topicsLimit);

        $articles = $searchResult['items']
            ->take($articlesLimit)
            ->map(function (array $row) {
                /** @var BlogArticle $article */
                $article = $row['article'];
                $card = $this->presenter->card($article);

                return [
                    'id' => $article->id,
                    'title' => $article->title,
                    'slug' => $article->slug,
                    'url' => route('blog.show', $article->slug),
                    'excerpt' => $article->excerpt ? Str::limit(trim($article->excerpt), 120) : '',
                    'topic_name' => $article->category?->name,
                    'topic_slug' => $article->category?->slug,
                    'reading_time' => $card['reading_minutes'] ?? 1,
                    'image_url' => $card['cover']['url'] ?? null,
                    'matched_via_synonym' => $row['matched_via_synonym'],
                ];
            })
            ->values()
            ->all();

        return [
            'query' => $cleanQuery,
            'normalized_query' => $expanded['normalized'],
            'synonym_terms' => $expanded['synonym_terms'],
            'topics' => $matchedTopics,
            'articles' => $articles,
            'popular_queries' => $popularQueries,
            'total_matches' => $searchResult['items']->count(),
        ];
    }

    /**
     * Términos más buscados con resultados en los últimos 90 días, con fallback curado.
     *
     * @return list<string>
     */
    public function popularQueries(int $limit = 5): array
    {
        $rows = BlogSearchLog::query()
            ->select('normalized_query', DB::raw('MAX(query) as display_query'), DB::raw('COUNT(*) as total'))
            ->where('results_count', '>', 0)
            ->where('created_at', '>=', now()->subDays(90))
            ->groupBy('normalized_query')
            ->orderByDesc('total')
            ->limit($limit)
            ->get();

        $result = [];
        $seen = [];

        foreach ($rows as $row) {
            $norm = (string) $row->normalized_query;
            $label = trim((string) $row->display_query);

            if ($norm !== '' && $label !== '' && ! isset($seen[$norm])) {
                $seen[$norm] = true;
                $result[] = $label;
            }
        }

        if (count($result) < $limit) {
            foreach (config('health_education_search.fallback_popular_queries', []) as $fallback) {
                $label = trim((string) $fallback);
                $norm = $this->normalize($label);

                if ($norm !== '' && ! isset($seen[$norm])) {
                    $seen[$norm] = true;
                    $result[] = $label;
                }

                if (count($result) >= $limit) {
                    break;
                }
            }
        }

        return array_slice($result, 0, $limit);
    }

    public function logSearch(
        string $query,
        int $resultsCount,
        ?string $topicSlug = null,
        string $source = BlogSearchLog::SOURCE_PAGE,
        ?int $clickedArticleId = null,
    ): ?BlogSearchLog {
        $cleanQuery = trim(mb_substr($query, 0, 160));
        $normalized = $this->normalize($cleanQuery);

        if ($normalized === '') {
            return null;
        }

        return BlogSearchLog::query()->create([
            'query' => $cleanQuery,
            'normalized_query' => $normalized,
            'topic_slug' => $topicSlug ? trim(mb_substr($topicSlug, 0, 120)) : null,
            'results_count' => max(0, $resultsCount),
            'source' => in_array($source, BlogSearchLog::SOURCES, true) ? $source : BlogSearchLog::SOURCE_PAGE,
            'clicked_article_id' => $clickedArticleId,
        ]);
    }

    /**
     * @param  array{normalized: string, tokens: list<string>, synonym_normalized: list<string>}  $expanded
     * @return array{score: int, matched_via_synonym: bool}
     */
    private function scoreArticle(BlogArticle $article, array $expanded): array
    {
        $title = $this->normalize((string) $article->title);
        $excerpt = $this->normalize((string) ($article->excerpt ?? ''));
        $category = $this->normalize((string) ($article->category?->name ?? ''));
        $seo = $this->normalize(trim((string) ($article->seo_title ?? '').' '.(string) ($article->seo_description ?? '')));
        $content = $this->normalize($this->renderer->plainText($article->blocks()));

        $q = $expanded['normalized'];
        $tokens = $expanded['tokens'];

        $directScore = 0;

        if ($title === $q) {
            $directScore += 140;
        } elseif (str_contains($title, $q)) {
            $directScore += 100;
        }

        if ($excerpt !== '' && str_contains($excerpt, $q)) {
            $directScore += 60;
        }

        if ($category !== '' && str_contains($category, $q)) {
            $directScore += 55;
        }

        if ($seo !== '' && str_contains($seo, $q)) {
            $directScore += 35;
        }

        if ($content !== '' && str_contains($content, $q)) {
            $directScore += 30;
        }

        if (count($tokens) > 1) {
            $allInTitle = true;
            $allInCombined = true;
            $combined = trim($title.' '.$excerpt.' '.$category.' '.$seo.' '.$content);
            $matchedTokenCount = 0;

            foreach ($tokens as $token) {
                if (! str_contains($title, $token)) {
                    $allInTitle = false;
                }

                if (! str_contains($combined, $token)) {
                    $allInCombined = false;
                } else {
                    $matchedTokenCount++;
                    if (mb_strlen($token) >= 3) {
                        if (str_contains($title, $token)) {
                            $directScore += 18;
                        } elseif (str_contains($excerpt, $token) || str_contains($category, $token)) {
                            $directScore += 12;
                        } else {
                            $directScore += 6;
                        }
                    }
                }
            }

            if ($allInTitle) {
                $directScore += 65;
            } elseif ($allInCombined && $matchedTokenCount === count($tokens)) {
                $directScore += 35;
            }
        }

        if ($directScore > 0) {
            return ['score' => $directScore, 'matched_via_synonym' => false];
        }

        $synonymScore = 0;

        foreach ($expanded['synonym_normalized'] as $synonym) {
            if (str_contains($title, $synonym)) {
                $synonymScore += 28;
            } elseif ($category !== '' && str_contains($category, $synonym)) {
                $synonymScore += 24;
            } elseif ($excerpt !== '' && str_contains($excerpt, $synonym)) {
                $synonymScore += 18;
            } elseif ($seo !== '' && str_contains($seo, $synonym)) {
                $synonymScore += 14;
            } elseif ($content !== '' && str_contains($content, $synonym)) {
                $synonymScore += 12;
            }
        }

        if ($synonymScore > 0) {
            return ['score' => $synonymScore, 'matched_via_synonym' => true];
        }

        return ['score' => 0, 'matched_via_synonym' => false];
    }

    /**
     * @param  array{normalized: string, tokens: list<string>, synonym_normalized: list<string>}  $expanded
     * @return list<array{name: string, slug: string, articles_count: int, url: string}>
     */
    private function matchingTopics(array $expanded, int $limit): array
    {
        $categories = BlogCategory::query()
            ->active()
            ->withCount(['articles as public_articles_count' => fn ($q) => $q->publiclyVisible()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $q = $expanded['normalized'];
        $tokens = $expanded['tokens'];
        $synonyms = $expanded['synonym_normalized'];

        return $categories
            ->map(function (BlogCategory $cat) use ($q, $tokens, $synonyms) {
                $name = $this->normalize((string) $cat->name);
                $desc = $this->normalize((string) ($cat->description ?? ''));
                $score = 0;

                if ($name === $q) {
                    $score += 100;
                } elseif (str_contains($name, $q)) {
                    $score += 70;
                } elseif ($desc !== '' && str_contains($desc, $q)) {
                    $score += 40;
                }

                foreach ($tokens as $token) {
                    if (mb_strlen($token) >= 3 && (str_contains($name, $token) || str_contains($desc, $token))) {
                        $score += 15;
                    }
                }

                if ($score === 0) {
                    foreach ($synonyms as $synonym) {
                        if (str_contains($name, $synonym) || ($desc !== '' && str_contains($desc, $synonym))) {
                            $score += 12;
                        }
                    }
                }

                if ($score <= 0) {
                    return null;
                }

                return [
                    'score' => $score,
                    'articles_count' => (int) $cat->public_articles_count,
                    'data' => [
                        'name' => $cat->name,
                        'slug' => $cat->slug,
                        'articles_count' => (int) $cat->public_articles_count,
                        'url' => route('blog.category', $cat->slug),
                    ],
                ];
            })
            ->filter()
            ->sort(fn (array $a, array $b) => ($b['score'] <=> $a['score']) ?: ($b['articles_count'] <=> $a['articles_count']))
            ->take($limit)
            ->pluck('data')
            ->values()
            ->all();
    }
}
