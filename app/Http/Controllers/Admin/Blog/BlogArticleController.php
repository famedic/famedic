<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Enums\BlogArticleStatus;
use App\Http\Controllers\Blog\BlogController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Blog\SaveBlogArticleRequest;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogHomeSetting;
use App\Services\Blog\BlogArticleService;
use App\Services\Blog\BlogAuthorProfiles;
use App\Services\Blog\BlogContentRenderer;
use App\Services\Blog\BlogContentValidator;
use App\Services\Blog\BlogCtaDestinations;
use App\Services\Blog\BlogMediaService;
use App\Services\Blog\BlogPresenter;
use App\Support\Blog\BlogAccess;
use App\Support\Blog\HealthEducationIcons;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BlogArticleController extends Controller
{
    public function __construct(
        private readonly BlogArticleService $articles,
        private readonly BlogMediaService $media,
        private readonly BlogCtaDestinations $destinations,
        private readonly BlogPresenter $presenter,
        private readonly BlogAuthorProfiles $profiles,
        private readonly BlogContentRenderer $renderer,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', BlogArticle::class);

        $user = $request->user();
        $manageAll = BlogAccess::canManageAll($user);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:draft,published,scheduled,live'],
            'category' => ['nullable', 'integer'],
            'author' => ['nullable', 'integer'],
            'feature' => ['nullable', 'in:recommended,no_cover,with_cover,no_excerpt,no_category,incomplete'],
            'sort' => ['nullable', 'in:updated,oldest,published,title_asc,title_desc,created'],
        ]);

        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? '');
        $feature = (string) ($filters['feature'] ?? '');
        $sort = (string) ($filters['sort'] ?? '') ?: 'updated';
        $recommendedIds = $this->recommendedArticleIds();

        // Alcance del usuario: el escritor sólo ve los artículos de su perfil de autor.
        $scoped = fn () => BlogArticle::query()
            ->when(! $manageAll, fn ($query) => $query->whereHas('author', fn ($q) => $q->where('administrator_id', $user->administrator->id)));

        // Filtros distintos al estado (se reutilizan para los conteos por estado).
        $applyCommon = function ($query) use ($filters, $search, $feature, $recommendedIds) {
            if ($search !== '') {
                $like = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q
                    ->where('title', 'like', $like)
                    ->orWhere('slug', 'like', $like)
                    ->orWhere('excerpt', 'like', $like));
            }

            $query
                ->when($filters['category'] ?? null, fn ($q, $categoryId) => $q->where('blog_category_id', $categoryId))
                ->when($filters['author'] ?? null, fn ($q, $authorId) => $q->where('blog_author_profile_id', $authorId));

            match ($feature) {
                'recommended' => $recommendedIds === [] ? $query->whereRaw('1 = 0') : $query->whereIn('id', $recommendedIds),
                'no_cover' => $query->whereNull('cover_media_id'),
                'with_cover' => $query->whereNotNull('cover_media_id'),
                'no_excerpt' => $query->where(fn ($q) => $q->whereNull('excerpt')->orWhere('excerpt', '')),
                'no_category' => $query->whereNull('blog_category_id'),
                'incomplete' => $query->where(fn ($q) => $q
                    ->whereNull('cover_media_id')
                    ->orWhereNull('blog_category_id')
                    ->orWhereNull('excerpt')
                    ->orWhere('excerpt', '')),
                default => null,
            };

            return $query;
        };

        $applyStatus = function ($query, string $status) {
            return match ($status) {
                'draft' => $query->where('status', BlogArticleStatus::Draft->value),
                // Compatibilidad: "published" incluye también los programados (comportamiento anterior).
                'published' => $query->where('status', BlogArticleStatus::Published->value),
                'live' => $query->publiclyVisible(),
                'scheduled' => $query->where('status', BlogArticleStatus::Published->value)->where('published_at', '>', now()),
                default => $query,
            };
        };

        $query = $applyStatus($applyCommon($scoped()), $status)
            ->with(['category', 'author.photo', 'cover']);

        match ($sort) {
            'oldest' => $query->orderBy('updated_at')->orderBy('id'),
            'created' => $query->orderByDesc('created_at')->orderByDesc('id'),
            'published' => $query->orderByRaw('published_at IS NULL')->orderByDesc('published_at')->orderByDesc('id'),
            'title_asc' => $query->orderBy('title')->orderBy('id'),
            'title_desc' => $query->orderByDesc('title')->orderByDesc('id'),
            default => $query->orderByDesc('updated_at')->orderByDesc('id'),
        };

        $articles = $query
            ->paginate(20)
            ->withQueryString()
            ->through(function (BlogArticle $article) use ($user, $recommendedIds) {
                $scheduled = $article->isPublished() && $article->published_at !== null && $article->published_at->gt(now());
                $displayStatus = $article->isPublished() ? ($scheduled ? 'scheduled' : 'published') : 'draft';

                return [
                    'id' => $article->id,
                    'title' => $article->title ?: 'Sin título',
                    'slug' => $article->slug,
                    'excerpt' => $article->excerpt,
                    'status' => $article->status->value,
                    'status_label' => $article->status->label(),
                    'display_status' => $displayStatus,
                    'display_status_label' => ['draft' => 'Borrador', 'published' => 'Publicado', 'scheduled' => 'Programado'][$displayStatus],
                    'category' => $article->category?->name,
                    'category_color' => HealthEducationIcons::color($article->category?->color),
                    'thumbnail' => $this->media->url($article->cover, 'thumb', true),
                    'has_cover' => $article->cover_media_id !== null,
                    'is_recommended' => in_array($article->id, $recommendedIds, true),
                    'reading_minutes' => $this->renderer->readingMinutes($article->blocks()),
                    'missing' => array_values(array_filter([
                        $article->cover_media_id === null ? 'Sin portada' : null,
                        $article->blog_category_id === null ? 'Sin tema' : null,
                        trim((string) $article->excerpt) === '' ? 'Sin extracto' : null,
                    ])),
                    'duplicate_url' => route('admin.blog.articles.duplicate', $article),
                    'author' => $article->author?->display_name,
                    'author_photo' => $article->author ? $this->media->url($article->author->photo, 'thumb', true) : null,
                    'updated_label' => $article->updated_at?->copy()->locale('es')->diffForHumans(),
                    'updated_date' => $this->shortDate($article->updated_at),
                    'published_label' => $article->isPublished() ? $this->presenter->dateLabel($article->published_at) : null,
                    'published_short' => $article->isPublished() ? $this->shortDate($article->published_at) : null,
                    'public_url' => $article->isPubliclyVisible() ? route('blog.show', $article->slug) : null,
                    'edit_url' => route('admin.blog.articles.edit', $article),
                    'preview_url' => route('admin.blog.articles.preview', $article),
                    'can_delete' => $user->can('delete', $article),
                ];
            });

        // Conteos por estado: respetan búsqueda, tema, autor y tipo, pero no el estado elegido.
        $forCounts = $applyCommon($scoped());
        $statusCounts = [
            'all' => (clone $forCounts)->count(),
            'published' => (clone $forCounts)->where('status', BlogArticleStatus::Published->value)->count(),
            'live' => (clone $forCounts)->publiclyVisible()->count(),
            'scheduled' => (clone $forCounts)->where('status', BlogArticleStatus::Published->value)->where('published_at', '>', now())->count(),
            'draft' => (clone $forCounts)->where('status', BlogArticleStatus::Draft->value)->count(),
        ];

        // Resumen global dentro del alcance del usuario (sin filtros), para las tarjetas rápidas.
        $summary = [
            'total' => $scoped()->count(),
            'published' => $scoped()->where('status', BlogArticleStatus::Published->value)->count(),
            'live' => $scoped()->publiclyVisible()->count(),
            'scheduled' => $scoped()->where('status', BlogArticleStatus::Published->value)->where('published_at', '>', now())->count(),
            'draft' => $scoped()->where('status', BlogArticleStatus::Draft->value)->count(),
            'recommended' => $recommendedIds === [] ? 0 : $scoped()->whereIn('id', $recommendedIds)->count(),
            'no_cover' => $scoped()->whereNull('cover_media_id')->count(),
            'incomplete' => $scoped()->where(fn ($q) => $q
                ->whereNull('cover_media_id')
                ->orWhereNull('blog_category_id')
                ->orWhereNull('excerpt')
                ->orWhere('excerpt', ''))->count(),
        ];

        return Inertia::render('Admin/Blog/Articles/Index', [
            'articles' => $articles,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'category' => isset($filters['category']) ? (string) $filters['category'] : '',
                'author' => isset($filters['author']) ? (string) $filters['author'] : '',
                'feature' => $feature,
                'sort' => $sort,
            ],
            'categories' => BlogCategory::query()->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name]),
            'authors' => $manageAll
                ? BlogAuthorProfile::query()->orderBy('display_name')->get(['id', 'display_name', 'is_active'])
                    ->map(fn ($a) => ['value' => (string) $a->id, 'label' => $a->display_name.($a->is_active ? '' : ' (inactivo)')])
                : [],
            'statusOptions' => collect(BlogArticleStatus::cases())->map(fn ($status) => ['value' => $status->value, 'label' => $status->label()]),
            'statusCounts' => $statusCounts,
            'summary' => $summary,
            'totalInScope' => $summary['total'],
            'capabilities' => $this->capabilities($request),
        ]);
    }

    /** IDs de artículos elegidos como recomendados en el Home (sólo lectura). */
    private function recommendedArticleIds(): array
    {
        $settings = BlogHomeSetting::query()->where('key', BlogHomeSetting::HOME)->first()?->settings;
        $ids = is_array($settings) ? ($settings['recommended_article_ids'] ?? []) : [];

        return collect(is_array($ids) ? $ids : [])
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT) !== false)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    private function shortDate(?\Illuminate\Support\Carbon $date): ?string
    {
        return $date?->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('D MMM YYYY');
    }

    public function create(Request $request)
    {
        $this->authorize('create', BlogArticle::class);

        $initialTitle = trim(mb_substr((string) $request->query('title', ''), 0, 160));

        return Inertia::render('Admin/Blog/Articles/Edit', [
            'article' => null,
            'initialTitle' => $initialTitle,
            ...$this->formOptions($request, null),
        ]);
    }

    public function store(SaveBlogArticleRequest $request)
    {
        $this->authorize('create', BlogArticle::class);

        $action = $request->input('action', BlogArticleService::ACTION_SAVE);
        $article = $this->articles->save(null, $request->validated(), $request->user(), $action);

        return redirect()
            ->route('admin.blog.articles.edit', $article)
            ->flashMessage($action === BlogArticleService::ACTION_PUBLISH ? 'Artículo publicado.' : 'Borrador guardado.');
    }

    public function edit(Request $request, BlogArticle $article)
    {
        $this->authorize('update', $article);

        return Inertia::render('Admin/Blog/Articles/Edit', [
            'article' => $this->editorData($article),
            ...$this->formOptions($request, $article),
        ]);
    }

    public function update(SaveBlogArticleRequest $request, BlogArticle $article)
    {
        $this->authorize('update', $article);

        $action = $request->input('action', BlogArticleService::ACTION_SAVE);

        if ($action === BlogArticleService::ACTION_PUBLISH) {
            $this->authorize('publish', $article);
        }

        $wasPublished = $article->isPublished();
        $this->articles->save($article, $request->validated(), $request->user(), $action);

        $message = match (true) {
            $action === BlogArticleService::ACTION_PUBLISH && ! $wasPublished => 'Artículo publicado.',
            $wasPublished => 'Cambios publicados.',
            default => 'Borrador guardado.',
        };

        return redirect()->route('admin.blog.articles.edit', $article)->flashMessage($message);
    }

    /**
     * Duplica un artículo como borrador nuevo (mismo contenido, portada y tema).
     */
    public function duplicate(Request $request, BlogArticle $article)
    {
        $this->authorize('update', $article);
        $this->authorize('create', BlogArticle::class);

        $copy = $this->articles->duplicate($article, $request->user());

        return redirect()->route('admin.blog.articles.edit', $copy)->flashMessage('Artículo duplicado como borrador.');
    }

    public function unpublish(Request $request, BlogArticle $article)
    {
        $this->authorize('unpublish', $article);

        $this->articles->unpublish($article, $request->user());

        return redirect()->route('admin.blog.articles.edit', $article)
            ->flashMessage('El artículo se retiró del sitio y volvió a borrador.');
    }

    public function destroy(BlogArticle $article)
    {
        $this->authorize('delete', $article);

        $this->articles->delete($article);

        return redirect()->route('admin.blog.articles.index')->flashMessage('Borrador eliminado.');
    }

    /**
     * Vista previa autenticada: mismo renderizador que la página pública,
     * fuera del índice (noindex) y de cualquier caché compartida (no-store).
     */
    public function preview(Request $request, BlogArticle $article, BlogController $public)
    {
        $this->authorize('preview', $article);

        $article->load(['category', 'author.photo', 'cover']);

        $response = $public->renderArticle($article, true)->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow, noarchive');

        return $response;
    }

    private function editorData(BlogArticle $article): array
    {
        $article->loadMissing(['author', 'category', 'cover']);
        $blocks = $article->blocks();
        $mediaById = $this->media->loadMany(collect($blocks)->flatMap(fn ($block) => BlogContentValidator::blockMediaIds($block)));

        return [
            'id' => $article->id,
            'published_at' => $article->published_at?->copy()->timezone(config('app.timezone'))->format('Y-m-d\TH:i'),
            'title' => $article->title ?? '',
            'slug' => $article->slug,
            'excerpt' => $article->excerpt ?? '',
            'cover_media_id' => $article->cover_media_id,
            'cover_media' => $this->media->presentForEditor($article->cover),
            'cover_alt' => $article->cover_alt ?? '',
            'blog_author_profile_id' => $article->blog_author_profile_id,
            'author_name' => $article->author?->display_name,
            'blog_category_id' => $article->blog_category_id,
            'seo_title' => $article->seo_title ?? '',
            'seo_description' => $article->seo_description ?? '',
            'comments_mode' => $article->comments_mode ?: BlogArticle::COMMENTS_MODE_INHERIT,
            'reactions_mode' => $article->reactions_mode ?: BlogArticle::REACTIONS_MODE_INHERIT,
            'blocks' => collect($blocks)->map(function (array $block) use ($mediaById) {
                $mediaId = $block['data']['media_id'] ?? null;

                if (($block['type'] ?? null) === 'steps') {
                    $block['data']['items'] = collect($block['data']['items'] ?? [])->map(fn ($item) => [
                        ...$item,
                        'media' => ($item['media_id'] ?? null) ? $this->media->presentForEditor($mediaById->get((int) $item['media_id'])) : null,
                    ])->all();
                }

                return [
                    ...$block,
                    'media' => $mediaId ? $this->media->presentForEditor($mediaById->get((int) $mediaId)) : null,
                ];
            })->all(),
            'status' => $article->status->value,
            'status_label' => $article->status->label(),
            'published_label' => $article->isPublished() ? $this->presenter->dateLabel($article->published_at) : null,
            'has_been_published' => $article->hasBeenPublished(),
            'public_url' => $article->isPubliclyVisible() ? route('blog.show', $article->slug) : null,
            'preview_url' => route('admin.blog.articles.preview', $article),
            'updated_at' => $article->updated_at?->toIso8601String(),
        ];
    }

    private function formOptions(Request $request, ?BlogArticle $article): array
    {
        $user = $request->user();
        $manageAll = BlogAccess::canManageAll($user);

        return [
            'categories' => BlogCategory::query()
                ->where(fn ($q) => $q->where('is_active', true)->when($article?->blog_category_id, fn ($inner, $id) => $inner->orWhere('id', $id)))
                ->orderBy('name')
                ->get(['id', 'name', 'is_active'])
                ->map(fn ($c) => ['value' => $c->id, 'label' => $c->name.($c->is_active ? '' : ' (inactiva)')]),
            'authors' => $manageAll
                ? BlogAuthorProfile::query()->orderBy('display_name')->get(['id', 'display_name', 'is_active'])
                    ->map(fn ($a) => ['value' => $a->id, 'label' => $a->display_name.($a->is_active ? '' : ' (inactivo)')])
                : [],
            'ownAuthor' => $manageAll ? null : ['name' => $this->profiles->forAdministrator($user->administrator)->display_name],
            'ctaOptions' => $this->destinations->editorOptions(),
            'mediaConfig' => $this->media->editorConfig(),
            'aiAvailable' => filled(config('services.openai.key')),
            'iconOptions' => HealthEducationIcons::options(HealthEducationIcons::ICONS),
            'capabilities' => [
                ...$this->capabilities($request),
                'delete' => $article ? $user->can('delete', $article) : false,
            ],
        ];
    }

    private function capabilities(Request $request): array
    {
        $user = $request->user();

        return [
            'create' => $user->can('create', BlogArticle::class),
            'manageAll' => BlogAccess::canManageAll($user),
            'manageCategories' => BlogAccess::canManageCategories($user),
        ];
    }
}
