<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Services\Blog\BlogAiAssistant;
use App\Services\Blog\BlogAiException;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Sugerencias de IA (OpenAI) para los editores del blog. Sólo devuelve texto
 * sugerido; el editor decide si lo usa y debe guardar el formulario.
 */
class BlogAiController extends Controller
{
    public function __construct(private readonly BlogAiAssistant $assistant) {}

    public function authorBio(Request $request): JsonResponse
    {
        abort_unless(BlogAccess::canAccess($request->user()), 403);

        $data = $request->validate([
            'mode' => ['nullable', Rule::in(BlogAiAssistant::BIO_MODES)],
            'tone' => ['nullable', Rule::in(BlogAiAssistant::TONES)],
            'length' => ['nullable', Rule::in(BlogAiAssistant::LENGTHS)],
            'display_name' => ['nullable', 'string', 'max:120'],
            'headline' => ['nullable', 'string', 'max:160'],
            'bio' => ['nullable', 'string', 'max:1000'],
            'instructions' => ['nullable', 'string', 'max:600'],
            'author_id' => ['nullable', 'integer', 'exists:blog_author_profiles,id'],
        ]);

        if (! empty($data['author_id'])) {
            $this->authorize('update', BlogAuthorProfile::findOrFail((int) $data['author_id']));
        } else {
            $this->authorize('create', BlogAuthorProfile::class);
        }

        if (($data['mode'] ?? 'generate') === 'improve' && blank($data['bio'] ?? null)) {
            return response()->json([
                'message' => 'Escribe una biografía antes de pedir que la mejore.',
                'errors' => ['bio' => ['Escribe una biografía antes de pedir que la mejore.']],
            ], 422);
        }

        if (blank($data['display_name'] ?? null) && blank($data['bio'] ?? null) && blank($data['headline'] ?? null)) {
            return response()->json([
                'message' => 'Escribe al menos el nombre o el cargo del autor para generar la biografía.',
                'errors' => ['display_name' => ['Escribe al menos el nombre o el cargo del autor para generar la biografía.']],
            ], 422);
        }

        return $this->respond(fn () => $this->assistant->authorBio($data));
    }

    public function article(Request $request): JsonResponse
    {
        abort_unless(BlogAccess::canAccess($request->user()), 403);

        $data = $request->validate([
            'task' => ['required', Rule::in(BlogAiAssistant::ARTICLE_TASKS)],
            'tone' => ['nullable', Rule::in(BlogAiAssistant::TONES)],
            'title' => ['nullable', 'string', 'max:180'],
            'category' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:300'],
            'content' => ['nullable', 'string', 'max:20000'],
            'text' => ['nullable', 'string', 'max:8000'],
            'instructions' => ['nullable', 'string', 'max:600'],
            'article_id' => ['nullable', 'integer', 'exists:blog_articles,id'],
        ]);

        if (! empty($data['article_id'])) {
            $this->authorize('update', BlogArticle::findOrFail((int) $data['article_id']));
        } else {
            $this->authorize('create', BlogArticle::class);
        }

        if (blank($data['title'] ?? null) && blank($data['content'] ?? null) && blank($data['text'] ?? null) && blank($data['excerpt'] ?? null)) {
            return response()->json([
                'message' => 'Escribe al menos el título o algo de contenido antes de pedir ayuda a la IA.',
                'errors' => ['title' => ['Escribe al menos el título o algo de contenido antes de pedir ayuda a la IA.']],
            ], 422);
        }

        return $this->respond(fn () => $this->assistant->article($data));
    }

    public function fullArticle(Request $request): JsonResponse
    {
        abort_unless(BlogAccess::canAccess($request->user()), 403);

        $data = $request->validate([
            'topic' => ['required', 'string', 'min:3', 'max:220'],
            'category_name' => ['nullable', 'string', 'max:120'],
            'audience' => ['nullable', Rule::in(BlogAiAssistant::FULL_ARTICLE_AUDIENCES)],
            'tone' => ['nullable', Rule::in(BlogAiAssistant::FULL_ARTICLE_TONES)],
            'length' => ['nullable', Rule::in(BlogAiAssistant::FULL_ARTICLE_LENGTHS)],
            'anti_ai_rules' => ['nullable', 'array'],
            'anti_ai_rules.*' => [Rule::in(BlogAiAssistant::ANTI_AI_RULES)],
            'include_blocks' => ['nullable', 'array'],
            'include_blocks.*' => [Rule::in(BlogAiAssistant::INCLUDE_BLOCKS)],
            'editor_notes' => ['nullable', 'string', 'max:2000'],
            'product' => ['nullable', 'array'],
            'product.kind' => ['nullable', 'string', 'max:60'],
            'product.value' => ['nullable', 'max:120'],
            'product.id' => ['nullable', 'integer'],
            'product.brand' => ['nullable', 'string', 'max:60'],
            'product.category_id' => ['nullable', 'integer'],
            'product.link_id' => ['nullable', 'integer'],
            'product.path' => ['nullable', 'string', 'max:255'],
            'product.slug' => ['nullable', 'string', 'max:160'],
            'product.label' => ['nullable', 'string', 'max:200'],
            'product.meta' => ['nullable', 'string', 'max:200'],
            'product.url' => ['nullable', 'string', 'max:255'],
            'product.href' => ['nullable', 'string', 'max:255'],
            'product.target' => ['nullable', 'array'],
            'article_id' => ['nullable', 'integer', 'exists:blog_articles,id'],
        ]);

        if (! empty($data['article_id'])) {
            $this->authorize('update', BlogArticle::findOrFail((int) $data['article_id']));
        } else {
            $this->authorize('create', BlogArticle::class);
        }

        return $this->respond(fn () => $this->assistant->fullArticle($data));
    }

    private function respond(callable $callback): JsonResponse
    {
        try {
            return response()->json(['suggestion' => $callback()]);
        } catch (BlogAiException $exception) {
            return response()->json(['message' => $exception->getMessage()], $exception->status);
        }
    }
}
