<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogComment;
use App\Models\BlogCommunitySetting;
use App\Services\Blog\BlogCommunityService;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class BlogCommunityController extends Controller
{
    public function __construct(
        private readonly BlogCommunityService $community,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $status = $request->string('status')->toString();
        if ($status !== '' && $status !== 'all' && ! in_array($status, BlogComment::STATUSES, true)) {
            $status = '';
        }

        $search = trim($request->string('search')->toString());
        $articleId = $request->integer('article_id') ?: null;

        $query = BlogComment::query()
            ->with(['article:id,title,slug', 'user:id,name,email', 'moderator:id,name'])
            ->when($status !== '' && $status !== 'all', fn ($q) => $q->where('status', $status))
            ->when($articleId, fn ($q) => $q->where('blog_article_id', $articleId))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('author_name', 'like', $like)
                        ->orWhere('author_email', 'like', $like)
                        ->orWhere('body', 'like', $like)
                        ->orWhereHas('article', fn ($aq) => $aq->where('title', 'like', $like));
                });
            })
            ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $comments = $query->paginate(20)->withQueryString()->through(fn (BlogComment $comment) => [
            'id' => $comment->id,
            'author_name' => $comment->author_name,
            'author_email' => $comment->author_email,
            'is_verified_user' => $comment->user_id !== null,
            'body' => $comment->body,
            'status' => $comment->status,
            'created_at' => $comment->created_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'moderated_at' => $comment->moderated_at?->timezone(config('app.timezone'))->format('d/m/Y H:i'),
            'moderator_name' => $comment->moderator?->name,
            'article' => $comment->article ? [
                'id' => $comment->article->id,
                'title' => $comment->article->title ?: '(Sin título)',
                'slug' => $comment->article->slug,
                'public_url' => route('blog.show', $comment->article->slug),
                'edit_url' => route('admin.blog.articles.edit', $comment->article->id),
            ] : null,
        ]);

        $countsByStatus = BlogComment::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'all' => (int) $countsByStatus->sum(),
            'pending' => (int) ($countsByStatus[BlogComment::STATUS_PENDING] ?? 0),
            'approved' => (int) ($countsByStatus[BlogComment::STATUS_APPROVED] ?? 0),
            'hidden' => (int) ($countsByStatus[BlogComment::STATUS_HIDDEN] ?? 0),
            'spam' => (int) ($countsByStatus[BlogComment::STATUS_SPAM] ?? 0),
        ];

        $articles = BlogArticle::query()
            ->whereHas('comments')
            ->orderBy('title')
            ->get(['id', 'title'])
            ->map(fn (BlogArticle $article) => [
                'value' => $article->id,
                'label' => $article->title ?: '(Sin título)',
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Blog/Comments/Index', [
            'settings' => $this->community->globalSettings(),
            'comments' => $comments,
            'counts' => $counts,
            'articles' => $articles,
            'filters' => [
                'status' => $status !== '' ? $status : 'all',
                'search' => $search,
                'article_id' => $articleId ? (string) $articleId : '',
            ],
            'capabilities' => [
                'manageAll' => true,
            ],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $validated = $request->validate([
            'comments_enabled' => ['required', 'boolean'],
            'comments_visible' => ['required', 'boolean'],
            'comments_allow_visitors' => ['required', 'boolean'],
            'comments_require_moderation' => ['required', 'boolean'],
            'reactions_enabled' => ['required', 'boolean'],
        ]);

        $setting = BlogCommunitySetting::query()->first() ?? new BlogCommunitySetting;
        $setting->fill([
            ...$validated,
            'updated_by_administrator_id' => $request->user()->administrator?->id,
        ]);
        $setting->save();

        return back()->flashMessage('Configuración de comentarios y reacciones actualizada.');
    }

    public function update(Request $request, BlogComment $comment): RedirectResponse
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in(BlogComment::STATUSES)],
        ]);

        $comment->update([
            'status' => $validated['status'],
            'moderated_by' => $request->user()->id,
            'moderated_at' => now(),
        ]);

        $labels = [
            BlogComment::STATUS_APPROVED => 'Comentario aprobado y visible en el artículo.',
            BlogComment::STATUS_HIDDEN => 'Comentario ocultado del sitio público.',
            BlogComment::STATUS_SPAM => 'Comentario marcado como spam.',
            BlogComment::STATUS_PENDING => 'Comentario movido a pendientes.',
        ];

        return back()->flashMessage($labels[$validated['status']] ?? 'Estado del comentario actualizado.');
    }

    public function destroy(Request $request, BlogComment $comment): RedirectResponse
    {
        abort_unless(BlogAccess::canManageAll($request->user()), 403);

        $comment->delete();

        return back()->flashMessage('Comentario eliminado definitivamente.');
    }
}
