<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogArticleReaction;
use App\Models\BlogComment;
use App\Models\BlogCommunitySetting;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Resuelve la configuración efectiva de comunidad (comentarios y reacciones)
 * por artículo y construye el payload público sin exponer datos privados.
 */
class BlogCommunityService
{
    public const VISITOR_COOKIE = 'famedic_blog_visitor';

    /**
     * @return array{
     *     comments_enabled: bool,
     *     comments_visible: bool,
     *     comments_allow_visitors: bool,
     *     comments_require_moderation: bool,
     *     reactions_enabled: bool
     * }
     */
    public function globalSettings(): array
    {
        $setting = BlogCommunitySetting::current();

        return [
            'comments_enabled' => (bool) $setting->comments_enabled,
            'comments_visible' => (bool) $setting->comments_visible,
            'comments_allow_visitors' => (bool) $setting->comments_allow_visitors,
            'comments_require_moderation' => (bool) $setting->comments_require_moderation,
            'reactions_enabled' => (bool) $setting->reactions_enabled,
        ];
    }

    /**
     * Combina la configuración global con los overrides propios del artículo.
     *
     * @return array{
     *     comments_visible: bool,
     *     comments_open: bool,
     *     allow_visitors: bool,
     *     require_moderation: bool,
     *     reactions_enabled: bool
     * }
     */
    public function resolveForArticle(BlogArticle $article): array
    {
        $global = $this->globalSettings();
        $commentsMode = $article->comments_mode ?: BlogArticle::COMMENTS_MODE_INHERIT;
        $reactionsMode = $article->reactions_mode ?: BlogArticle::REACTIONS_MODE_INHERIT;

        [$commentsVisible, $commentsOpen] = match ($commentsMode) {
            BlogArticle::COMMENTS_MODE_ENABLED => [true, true],
            BlogArticle::COMMENTS_MODE_DISABLED => [true, false],
            BlogArticle::COMMENTS_MODE_HIDDEN => [false, false],
            default => [
                $global['comments_visible'],
                $global['comments_visible'] && $global['comments_enabled'],
            ],
        };

        $reactionsEnabled = match ($reactionsMode) {
            BlogArticle::REACTIONS_MODE_ENABLED => true,
            BlogArticle::REACTIONS_MODE_DISABLED => false,
            default => $global['reactions_enabled'],
        };

        return [
            'comments_visible' => $commentsVisible,
            'comments_open' => $commentsOpen,
            'allow_visitors' => $global['comments_allow_visitors'],
            'require_moderation' => $global['comments_require_moderation'],
            'reactions_enabled' => $reactionsEnabled,
        ];
    }

    /**
     * Payload público completo para Blog/Show.jsx.
     */
    public function presentForArticle(BlogArticle $article, ?User $viewer, ?string $visitorToken): array
    {
        $effective = $this->resolveForArticle($article);
        $reactionSummary = $effective['reactions_enabled']
            ? $this->reactionSummary($article, $viewer, $visitorToken)
            : [
                'counts' => $this->emptyReactionCounts(),
                'viewer_reactions' => [],
            ];

        $approvedComments = $effective['comments_visible']
            ? $article->comments()
                ->approved()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get()
                ->map(fn (BlogComment $comment) => $this->presentPublicComment($comment))
                ->values()
                ->all()
            : [];

        return [
            'reactions' => [
                'enabled' => $effective['reactions_enabled'],
                'counts' => $reactionSummary['counts'],
                'viewer_reactions' => $reactionSummary['viewer_reactions'],
            ],
            'comments' => [
                'visible' => $effective['comments_visible'],
                'open' => $effective['comments_open'],
                'allow_visitors' => $effective['allow_visitors'],
                'require_moderation' => $effective['require_moderation'],
                'viewer' => [
                    'is_authenticated' => $viewer !== null,
                    'name' => $viewer ? NewsletterViewer::displayName($viewer) : null,
                ],
                'count' => count($approvedComments),
                'items' => $approvedComments,
            ],
        ];
    }

    /**
     * @return array{counts: array<string, int>, viewer_reactions: list<string>}
     */
    public function reactionSummary(BlogArticle $article, ?User $viewer, ?string $visitorToken): array
    {
        $counts = $this->emptyReactionCounts();

        $rows = BlogArticleReaction::query()
            ->select('reaction_type', DB::raw('COUNT(*) as total'))
            ->where('blog_article_id', $article->id)
            ->groupBy('reaction_type')
            ->get();

        foreach ($rows as $row) {
            if (array_key_exists($row->reaction_type, $counts)) {
                $counts[$row->reaction_type] = (int) $row->total;
            }
        }

        $viewerReactions = [];

        if ($viewer) {
            $viewerReactions = BlogArticleReaction::query()
                ->where('blog_article_id', $article->id)
                ->where('user_id', $viewer->id)
                ->pluck('reaction_type')
                ->values()
                ->all();
        } elseif ($visitorToken !== null && $visitorToken !== '') {
            $viewerReactions = BlogArticleReaction::query()
                ->where('blog_article_id', $article->id)
                ->whereNull('user_id')
                ->where('visitor_token', $visitorToken)
                ->pluck('reaction_type')
                ->values()
                ->all();
        }

        return [
            'counts' => $counts,
            'viewer_reactions' => $viewerReactions,
        ];
    }

    /**
     * Representación pública de un comentario (nunca expone correo ni ip_hash).
     */
    public function presentPublicComment(BlogComment $comment): array
    {
        $createdAt = $comment->created_at?->copy()->timezone(config('app.timezone'));

        return [
            'id' => $comment->id,
            'author_name' => $comment->author_name,
            'is_verified_user' => $comment->user_id !== null,
            'body' => $comment->body,
            'created_at' => $createdAt?->toIso8601String(),
            'created_at_label' => $this->formatDateLabel($createdAt),
        ];
    }

    public function pendingCommentsCount(): int
    {
        return BlogComment::query()
            ->where('status', BlogComment::STATUS_PENDING)
            ->count();
    }

    /**
     * @return array<string, int>
     */
    private function emptyReactionCounts(): array
    {
        $counts = [];

        foreach (BlogArticleReaction::TYPES as $type) {
            $counts[$type] = 0;
        }

        return $counts;
    }

    private function formatDateLabel(?Carbon $date): string
    {
        if (! $date) {
            return '';
        }

        $localized = $date->copy()->locale('es');

        if ($localized->diffInDays(now()) < 7) {
            return $localized->diffForHumans();
        }

        return $localized->translatedFormat('j M Y');
    }
}
