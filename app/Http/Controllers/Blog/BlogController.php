<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogSearchLog;
use App\Models\BlogSlugRedirect;
use App\Services\Blog\BlogCommunityService;
use App\Services\Blog\BlogPresenter;
use App\Services\Blog\BlogSeo;
use App\Services\Blog\BlogSlugs;
use App\Services\HomePageContentService;
use App\Services\Blog\HealthEducationHome;
use App\Services\Blog\NewsletterViewer;
use App\Services\HealthEducationSearchService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Educación en Salud (antes "Blog") público. Todas las consultas usan
 * BlogArticle::publiclyVisible().
 */
class BlogController extends Controller
{
    public function __construct(
        private readonly BlogPresenter $presenter,
        private readonly BlogSeo $seo,
        private readonly BlogSlugs $slugs,
        private readonly HealthEducationHome $home,
        private readonly HealthEducationSearchService $searchService,
        private readonly NewsletterViewer $newsletterViewer,
        private readonly BlogCommunityService $community,
    ) {}

    /**
     * Home del módulo. Con ?q= muestra resultados de búsqueda.
     */
    public function index(Request $request): Response
    {
        $search = $this->searchTerm($request);

        if ($search !== null) {
            return $this->articles($request);
        }

        $articles = $this->paginate(BlogArticle::query()->publiclyVisible(), $request);

        return $this->listing('index', $articles, null, null, $this->seo->forIndex($articles->currentPage()), [
            'recommended' => $this->home->recommendedArticles(3)->map(fn (BlogArticle $article) => $this->presenter->card($article))->all(),
            'searchMeta' => [
                'synonym_terms' => [],
                'popular_queries' => $this->searchService->popularQueries(5),
                'active_topic' => null,
            ],
        ]);
    }

    /**
     * Todos los artículos con búsqueda (?q=) y filtro por tema (?tema=slug).
     */
    public function articles(Request $request): Response
    {
        $search = $this->searchTerm($request);
        $topicSlug = $request->string('tema')->trim()->value() ?: null;
        $topic = $topicSlug ? BlogCategory::query()->active()->where('slug', $topicSlug)->first() : null;
        $synonymTerms = [];

        if ($search !== null) {
            $result = $this->searchService->paginateSearch(
                $search,
                $topic,
                $request,
                (int) config('blog.per_page', 9),
            );
            $articles = $result['paginator'];
            $synonymTerms = $result['synonym_terms'];

            if ($request->integer('page', 1) <= 1) {
                $this->searchService->logSearch(
                    query: $search,
                    resultsCount: $result['total_matches'],
                    topicSlug: $topic?->slug,
                    source: BlogSearchLog::SOURCE_PAGE,
                );
            }
        } else {
            $query = BlogArticle::query()->publiclyVisible()
                ->when($topic, fn (Builder $q) => $q->where('blog_category_id', $topic->id));
            $articles = $this->paginate($query, $request);
        }

        return $this->listing('articles', $articles, $topic, null, $this->seo->forArticles($articles->currentPage(), $search), [
            'search' => $search ?? '',
            'searchMeta' => [
                'synonym_terms' => $synonymTerms,
                'total_matches' => $articles->total(),
                'popular_queries' => $this->searchService->popularQueries(5),
                'active_topic' => $topic?->slug,
            ],
        ]);
    }

    public function topics(Request $request): Response
    {
        $articles = $this->paginate(BlogArticle::query()->publiclyVisible(), $request);

        return $this->listing('topics', $articles, null, null, $this->seo->forTopics());
    }

    public function category(Request $request, string $slug)
    {
        $category = BlogCategory::query()->active()->where('slug', $slug)->first();

        if (! $category) {
            $targetId = $this->slugs->redirectTarget(BlogSlugRedirect::CATEGORY, $slug);
            $target = $targetId ? BlogCategory::query()->active()->find($targetId) : null;

            abort_unless($target, 404);

            return redirect()->route('blog.category', array_filter([
                'slug' => $target->slug,
                'page' => $request->integer('page') > 1 ? $request->integer('page') : null,
            ]), 301);
        }

        $search = $this->searchTerm($request);
        $synonymTerms = [];

        if ($search !== null) {
            $result = $this->searchService->paginateSearch(
                $search,
                $category,
                $request,
                (int) config('blog.per_page', 9),
            );
            $articles = $result['paginator'];
            $synonymTerms = $result['synonym_terms'];

            if ($request->integer('page', 1) <= 1) {
                $this->searchService->logSearch(
                    query: $search,
                    resultsCount: $result['total_matches'],
                    topicSlug: $category->slug,
                    source: BlogSearchLog::SOURCE_PAGE,
                );
            }
        } else {
            $articles = $this->paginate($category->publicArticles(), $request);
        }

        return $this->listing('category', $articles, $category, null, $this->seo->forCategory($category, $articles->currentPage()), [
            'search' => $search ?? '',
            'searchMeta' => [
                'synonym_terms' => $synonymTerms,
                'total_matches' => $articles->total(),
                'popular_queries' => $this->searchService->popularQueries(5),
                'active_topic' => $category->slug,
            ],
        ]);
    }

    public function author(Request $request, string $slug): Response
    {
        $author = BlogAuthorProfile::query()->active()->where('slug', $slug)->first();

        abort_unless($author && $author->publicArticles()->exists(), 404);

        $articles = $this->paginate($author->publicArticles(), $request);

        return $this->listing('author', $articles, null, $author, $this->seo->forAuthor($author, $articles->currentPage()));
    }

    public function show(string $slug)
    {
        $article = BlogArticle::query()->publiclyVisible()->where('slug', $slug)->first();

        if (! $article) {
            // URL histórica: 301 sólo si el destino sigue visible; si no, 404 sin revelar nada.
            $targetId = $this->slugs->redirectTarget(BlogSlugRedirect::ARTICLE, $slug);
            $target = $targetId ? BlogArticle::query()->publiclyVisible()->find($targetId) : null;

            abort_unless($target, 404);

            return redirect()->route('blog.show', $target->slug, 301);
        }

        $article->load(['category', 'author.photo', 'cover']);

        return $this->renderArticle($article, false);
    }

    /**
     * Render compartido por la página pública y la vista previa autenticada.
     */
    public function renderArticle(BlogArticle $article, bool $preview): Response
    {
        $detail = $this->presenter->detail($article, true);
        $limit = (int) config('blog.related_limit', 3);

        $related = $article->blog_category_id
            ? BlogArticle::query()
                ->publiclyVisible()
                ->where('blog_category_id', $article->blog_category_id)
                ->whereKeyNot($article->id)
                ->with(['category', 'author', 'cover'])
                ->latest('published_at')
                ->limit($limit)
                ->get()
            : collect();

        if ($related->count() < $limit) {
            // Completa con los más recientes de otros temas.
            $related = $related->concat(
                BlogArticle::query()
                    ->publiclyVisible()
                    ->whereKeyNot($article->id)
                    ->whereNotIn('id', $related->pluck('id'))
                    ->with(['category', 'author', 'cover'])
                    ->latest('published_at')
                    ->limit($limit - $related->count())
                    ->get()
            );
        }

        $props = [
            'article' => $detail,
            'related' => $related->map(fn (BlogArticle $item) => $this->presenter->card($item))->values()->all(),
            'preview' => $preview ? [
                'status' => $article->status->value,
                'status_label' => $article->status->label(),
                'edit_url' => route('admin.blog.articles.edit', $article),
            ] : null,
            'categories' => $this->navCategories(),
            'topics' => $this->topicsList(),
            'home' => $this->home->present(),
            'homeShell' => $this->homeShell(),
            'newsletterViewer' => $this->newsletterViewer->for(request()->user()),
            'community' => $this->community->presentForArticle(
                $article,
                request()->user(),
                request()->cookie(BlogCommunityService::VISITOR_COOKIE),
            ),
            ...$this->seo->forArticle($article, $preview),
        ];

        return Inertia::render('Blog/Show', $props)
            ->withViewData(['blogFallback' => ['view' => 'show', 'props' => $props]]);
    }

    private function listing(string $mode, LengthAwarePaginator $articles, ?BlogCategory $category, ?BlogAuthorProfile $author, array $seo, array $extra = []): Response
    {
        $props = [
            'mode' => $mode,
            'articles' => $articles->through(fn (BlogArticle $article) => $this->presenter->card($article)),
            'category' => $category ? $this->presenter->category($category) : null,
            'author' => $author ? $this->presenter->author($author) : null,
            'categories' => $this->navCategories(),
            'topics' => $this->topicsList(),
            'home' => $this->home->present(),
            'homeShell' => $this->homeShell(),
            'newsletterViewer' => $this->newsletterViewer->for(request()->user()),
            'recommended' => [],
            'search' => '',
            'searchMeta' => [
                'synonym_terms' => [],
                'total_matches' => $articles->total(),
                'popular_queries' => [],
                'active_topic' => $category?->slug,
            ],
            ...$extra,
            ...$seo,
        ];

        return Inertia::render('Blog/Index', $props)
            ->withViewData(['blogFallback' => ['view' => 'index', 'props' => $props]]);
    }

    private function paginate($query, Request $request): LengthAwarePaginator
    {
        return $query
            ->with(['category', 'author', 'cover'])
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate((int) config('blog.per_page', 9))
            ->withQueryString();
    }

    private function searchTerm(Request $request): ?string
    {
        $term = trim(mb_substr((string) $request->query('q', ''), 0, 120));

        return $term !== '' ? $term : null;
    }

    /**
     * Categorías activas con al menos un artículo visible.
     */
    private function navCategories(): array
    {
        return BlogCategory::query()
            ->active()
            ->whereHas('articles', fn ($query) => $query->publiclyVisible())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BlogCategory $category) => $this->presenter->categoryLink($category))
            ->all();
    }

    /**
     * Todos los temas activos (con su número de artículos visibles).
     */
    private function topicsList(): array
    {
        return BlogCategory::query()
            ->active()
            ->withCount(['articles as public_articles_count' => fn ($query) => $query->publiclyVisible()])
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (BlogCategory $category) => [
                ...$this->presenter->categoryLink($category),
                'description' => $category->description,
                'articles_count' => (int) $category->public_articles_count,
            ])
            ->all();
    }

    private function homeShell(): array
    {
        $payload = app(HomePageContentService::class)->getPublicPayload();

        return [
            'header' => $payload['sections']['header']['content'] ?? [],
            'footer' => $payload['sections']['footer']['content'] ?? [],
        ];
    }
}
