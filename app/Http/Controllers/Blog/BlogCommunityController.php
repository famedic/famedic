<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogArticleReaction;
use App\Models\BlogComment;
use App\Services\Blog\BlogCommunityService;
use App\Services\Blog\NewsletterViewer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class BlogCommunityController extends Controller
{
    public function __construct(
        private readonly BlogCommunityService $community,
    ) {}

    public function toggleReaction(Request $request, string $slug): JsonResponse
    {
        $article = BlogArticle::query()->publiclyVisible()->where('slug', $slug)->firstOrFail();
        $effective = $this->community->resolveForArticle($article);

        abort_unless($effective['reactions_enabled'], 403, 'Las reacciones están desactivadas en este artículo.');

        $validated = $request->validate([
            'reaction_type' => ['required', 'string', Rule::in(BlogArticleReaction::TYPES)],
        ]);

        $type = $validated['reaction_type'];
        $user = $request->user();
        $visitorToken = null;
        $shouldSetCookie = false;

        if ($user) {
            $existing = BlogArticleReaction::query()
                ->where('blog_article_id', $article->id)
                ->where('reaction_type', $type)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                $existing->delete();
                $active = false;
            } else {
                BlogArticleReaction::create([
                    'blog_article_id' => $article->id,
                    'reaction_type' => $type,
                    'user_id' => $user->id,
                    'visitor_token' => null,
                ]);
                $active = true;
            }
        } else {
            $visitorToken = $this->resolveVisitorToken($request);

            if ($visitorToken === null) {
                $visitorToken = Str::random(40);
                $shouldSetCookie = true;
            }

            $existing = BlogArticleReaction::query()
                ->where('blog_article_id', $article->id)
                ->where('reaction_type', $type)
                ->whereNull('user_id')
                ->where('visitor_token', $visitorToken)
                ->first();

            if ($existing) {
                $existing->delete();
                $active = false;
            } else {
                BlogArticleReaction::create([
                    'blog_article_id' => $article->id,
                    'reaction_type' => $type,
                    'user_id' => null,
                    'visitor_token' => $visitorToken,
                ]);
                $active = true;
            }
        }

        $summary = $this->community->reactionSummary($article, $user, $visitorToken);

        $response = response()->json([
            'active' => $active,
            'counts' => $summary['counts'],
            'viewer_reactions' => $summary['viewer_reactions'],
        ]);

        if ($shouldSetCookie && $visitorToken !== null) {
            $response->cookie(
                BlogCommunityService::VISITOR_COOKIE,
                $visitorToken,
                60 * 24 * 365,
                '/',
                null,
                $request->isSecure(),
                true,
                false,
                'lax'
            );
        }

        return $response;
    }

    public function storeComment(Request $request, string $slug): JsonResponse
    {
        $article = BlogArticle::query()->publiclyVisible()->where('slug', $slug)->firstOrFail();
        $effective = $this->community->resolveForArticle($article);

        abort_unless(
            $effective['comments_visible'] && $effective['comments_open'],
            403,
            'Los comentarios están desactivados en este artículo.'
        );

        // Honeypot silencioso: finge éxito sin guardar nada.
        if (filled($request->input('website'))) {
            return response()->json([
                'status' => $effective['require_moderation'] ? BlogComment::STATUS_PENDING : BlogComment::STATUS_APPROVED,
                'message' => 'Gracias por tu comentario.',
                'comment' => null,
            ], 201);
        }

        $user = $request->user();

        if (! $user && ! $effective['allow_visitors']) {
            abort(403, 'Debes iniciar sesión para comentar en este artículo.');
        }

        if ($user) {
            $validated = $request->validate([
                'body' => ['required', 'string', 'min:3', 'max:1500'],
            ], [
                'body.required' => 'Escribe tu comentario antes de enviarlo.',
                'body.min' => 'Tu comentario debe tener al menos 3 caracteres.',
                'body.max' => 'Tu comentario no puede superar los 1,500 caracteres.',
            ]);

            $authorName = NewsletterViewer::displayName($user) ?: 'Usuario Famedic';
            $authorEmail = $user->email ? Str::lower(trim((string) $user->email)) : null;
        } else {
            $validated = $request->validate([
                'author_name' => ['required', 'string', 'min:2', 'max:120'],
                'author_email' => ['nullable', 'email', 'max:160'],
                'body' => ['required', 'string', 'min:3', 'max:1500'],
            ], [
                'author_name.required' => 'Por favor escribe tu nombre.',
                'author_name.min' => 'Tu nombre debe tener al menos 2 caracteres.',
                'author_email.email' => 'Ingresa un correo electrónico válido.',
                'body.required' => 'Escribe tu comentario antes de enviarlo.',
                'body.min' => 'Tu comentario debe tener al menos 3 caracteres.',
                'body.max' => 'Tu comentario no puede superar los 1,500 caracteres.',
            ]);

            $authorName = $this->sanitizePlainText($validated['author_name'], 120);
            $authorEmail = isset($validated['author_email']) && trim((string) $validated['author_email']) !== ''
                ? Str::lower(trim((string) $validated['author_email']))
                : null;
        }

        $body = $this->sanitizePlainText($validated['body'], 1500);

        if (mb_strlen($body) < 3) {
            return response()->json([
                'message' => 'Tu comentario debe tener al menos 3 caracteres.',
                'errors' => [
                    'body' => ['Tu comentario debe tener al menos 3 caracteres.'],
                ],
            ], 422);
        }

        $status = $effective['require_moderation']
            ? BlogComment::STATUS_PENDING
            : BlogComment::STATUS_APPROVED;

        $comment = BlogComment::create([
            'blog_article_id' => $article->id,
            'user_id' => $user?->id,
            'author_name' => $authorName,
            'author_email' => $authorEmail,
            'body' => $body,
            'status' => $status,
            'ip_hash' => hash('sha256', (string) $request->ip()),
        ]);

        return response()->json([
            'status' => $status,
            'message' => $status === BlogComment::STATUS_PENDING
                ? '¡Gracias! Tu comentario fue recibido y aparecerá en cuanto sea aprobado por nuestro equipo.'
                : '¡Comentario publicado! Gracias por compartir tu opinión.',
            'comment' => $status === BlogComment::STATUS_APPROVED
                ? $this->community->presentPublicComment($comment)
                : null,
        ], 201);
    }

    private function resolveVisitorToken(Request $request): ?string
    {
        $raw = (string) $request->cookie(BlogCommunityService::VISITOR_COOKIE, '');

        if ($raw === '' || ! preg_match('/^[A-Za-z0-9_-]{16,64}$/', $raw)) {
            return null;
        }

        return $raw;
    }

    private function sanitizePlainText(string $value, int $maxLength): string
    {
        $clean = strip_tags($value);
        $clean = preg_replace('/\r\n?/', "\n", $clean) ?? $clean;
        $clean = preg_replace('/\n{3,}/', "\n\n", $clean) ?? $clean;
        $clean = trim($clean);

        return mb_substr($clean, 0, $maxLength);
    }
}
