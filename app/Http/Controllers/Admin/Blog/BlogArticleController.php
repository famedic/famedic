<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Enums\BlogArticleStatus;
use App\Http\Controllers\Blog\BlogController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Blog\SaveBlogArticleRequest;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Services\Blog\BlogArticleService;
use App\Services\Blog\BlogAuthorProfiles;
use App\Services\Blog\BlogCtaDestinations;
use App\Services\Blog\BlogMediaService;
use App\Services\Blog\BlogPresenter;
use App\Support\Blog\BlogAccess;
use App\Support\Blog\HealthEducationIcons;
use App\Services\Blog\BlogContentValidator;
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
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', BlogArticle::class);

        $user = $request->user();
        $manageAll = BlogAccess::canManageAll($user);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:draft,published'],
            'category' => ['nullable', 'integer'],
        ]);

        $articles = BlogArticle::query()
            ->with(['category', 'author', 'cover'])
            ->when(! $manageAll, fn ($query) => $query->whereHas('author', fn ($q) => $q->where('administrator_id', $user->administrator->id)))
            ->filter($filters)
            ->latest('updated_at')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (BlogArticle $article) => [
                'id' => $article->id,
                'title' => $article->title ?: 'Sin título',
                'slug' => $article->slug,
                'status' => $article->status->value,
                'status_label' => $article->status->label(),
                'category' => $article->category?->name,
                'category_color' => HealthEducationIcons::color($article->category?->color),
                'thumbnail' => $this->media->url($article->cover, 'thumb', true),
                'duplicate_url' => route('admin.blog.articles.duplicate', $article),
                'author' => $article->author?->display_name,
                'updated_label' => $article->updated_at?->copy()->locale('es')->diffForHumans(),
                'published_label' => $article->isPublished() ? $this->presenter->dateLabel($article->published_at) : null,
                'public_url' => $article->isPubliclyVisible() ? route('blog.show', $article->slug) : null,
                'edit_url' => route('admin.blog.articles.edit', $article),
                'preview_url' => route('admin.blog.articles.preview', $article),
                'can_delete' => $user->can('delete', $article),
            ]);

        return Inertia::render('Admin/Blog/Articles/Index', [
            'articles' => $articles,
            'filters' => [
                'search' => $filters['search'] ?? '',
                'status' => $filters['status'] ?? '',
                'category' => isset($filters['category']) ? (string) $filters['category'] : '',
            ],
            'categories' => BlogCategory::query()->orderBy('name')->get(['id', 'name'])->map(fn ($c) => ['value' => (string) $c->id, 'label' => $c->name]),
            'statusOptions' => collect(BlogArticleStatus::cases())->map(fn ($status) => ['value' => $status->value, 'label' => $status->label()]),
            'capabilities' => $this->capabilities($request),
        ]);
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
