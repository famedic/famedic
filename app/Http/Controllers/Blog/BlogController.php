<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogSlugRedirect;
use App\Services\Blog\BlogPresenter;
use App\Services\Blog\BlogSeo;
use App\Services\Blog\BlogSlugs;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Blog público. Todas las consultas usan BlogArticle::publiclyVisible().
 */
class BlogController extends Controller
{
    public function __construct(
        private readonly BlogPresenter $presenter,
        private readonly BlogSeo $seo,
        private readonly BlogSlugs $slugs,
    ) {}

    public function index(Request $request): Response
    {
        $articles = $this->paginate(BlogArticle::query()->publiclyVisible(), $request);

        return $this->listing('index', $articles, null, null, $this->seo->forIndex($articles->currentPage()));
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

        $articles = $this->paginate($category->publicArticles(), $request);

        return $this->listing('category', $articles, $category, null, $this->seo->forCategory($category, $articles->currentPage()));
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
        $related = $article->blog_category_id
            ? BlogArticle::query()
                ->publiclyVisible()
                ->where('blog_category_id', $article->blog_category_id)
                ->whereKeyNot($article->id)
                ->with(['category', 'author', 'cover'])
                ->latest('published_at')
                ->limit((int) config('blog.related_limit', 3))
                ->get()
                ->map(fn (BlogArticle $item) => $this->presenter->card($item))
                ->all()
            : [];

        $props = [
            'article' => $detail,
            'related' => $related,
            'preview' => $preview ? [
                'status' => $article->status->value,
                'status_label' => $article->status->label(),
                'edit_url' => route('admin.blog.articles.edit', $article),
            ] : null,
            'categories' => $this->navCategories(),
            ...$this->seo->forArticle($article, $preview),
        ];

        return Inertia::render('Blog/Show', $props)
            ->withViewData(['blogFallback' => ['view' => 'show', 'props' => $props]]);
    }

    private function listing(string $mode, LengthAwarePaginator $articles, ?BlogCategory $category, ?BlogAuthorProfile $author, array $seo): Response
    {
        $props = [
            'mode' => $mode,
            'articles' => $articles->through(fn (BlogArticle $article) => $this->presenter->card($article)),
            'category' => $category ? $this->presenter->category($category) : null,
            'author' => $author ? $this->presenter->author($author) : null,
            'categories' => $this->navCategories(),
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

    /**
     * Categorías activas con al menos un artículo visible.
     */
    private function navCategories(): array
    {
        return BlogCategory::query()
            ->active()
            ->whereHas('articles', fn ($query) => $query->publiclyVisible())
            ->orderBy('name')
            ->get()
            ->map(fn (BlogCategory $category) => $this->presenter->categoryLink($category))
            ->all();
    }
}
