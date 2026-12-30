<?php

namespace App\Http\Controllers\Admin\Community;

use App\Http\Controllers\Controller;
use App\Models\CommunitySocialPost;
use App\Services\Community\CommunityEmbedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class CommunitySocialPostController extends Controller
{
    public function __construct(private readonly CommunityEmbedService $embeds) {}

    public function previewUrl(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:1024'],
        ]);

        $parsed = $this->embeds->parseSocialUrl($data['url']);
        if (! $parsed) {
            return response()->json([
                'message' => 'Ingresa una URL válida que inicie con http:// o https://.',
            ], 422);
        }

        return response()->json($parsed);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validatePost($request);
        $payload['sort_order'] = (int) CommunitySocialPost::query()->max('sort_order') + 1;

        CommunitySocialPost::create($payload);

        return redirect()
            ->route('admin.community.index', ['tab' => 'redes'])
            ->with('success', 'Publicación de red social agregada.');
    }

    public function update(Request $request, CommunitySocialPost $post): RedirectResponse
    {
        $payload = $this->validatePost($request);
        $post->update($payload);

        return redirect()
            ->route('admin.community.index', ['tab' => 'redes'])
            ->with('success', 'Publicación actualizada.');
    }

    public function destroy(CommunitySocialPost $post): RedirectResponse
    {
        $post->delete();

        return redirect()
            ->route('admin.community.index', ['tab' => 'redes'])
            ->with('success', 'Publicación eliminada.');
    }

    public function togglePublish(CommunitySocialPost $post): RedirectResponse
    {
        $post->update(['is_published' => ! $post->is_published]);

        return back()->with('success', $post->is_published ? 'Publicación visible.' : 'Publicación oculta.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        foreach ($data['ids'] as $index => $id) {
            CommunitySocialPost::query()->where('id', $id)->update(['sort_order' => $index + 1]);
        }

        return back()->with('success', 'Orden de publicaciones actualizado.');
    }

    private function validatePost(Request $request): array
    {
        $data = $request->validate([
            'platform' => ['nullable', 'string', 'in:instagram,facebook,tiktok,linkedin,x,youtube,other'],
            'title' => ['nullable', 'string', 'max:180'],
            'url' => ['required', 'string', 'max:1024'],
            'caption' => ['nullable', 'string', 'max:1000'],
            'thumbnail_url' => ['nullable', 'string', 'max:1024'],
            'is_published' => ['boolean'],
        ]);

        $parsed = $this->embeds->parseSocialUrl($data['url']);
        if (! $parsed) {
            throw ValidationException::withMessages([
                'url' => ['La URL debe iniciar con http:// o https://.'],
            ]);
        }

        if (! empty($data['thumbnail_url']) && ! $this->embeds->isSafeMediaUrl($data['thumbnail_url'])) {
            throw ValidationException::withMessages([
                'thumbnail_url' => ['La URL de imagen no es válida.'],
            ]);
        }

        return [
            'platform' => ($data['platform'] ?? null) ?: $parsed['platform'],
            'title' => ! empty($data['title']) ? trim($data['title']) : null,
            'url' => $parsed['url'],
            'embed_url' => $parsed['embed_url'],
            'caption' => ! empty($data['caption']) ? trim($data['caption']) : null,
            'thumbnail_url' => ! empty($data['thumbnail_url']) ? trim($data['thumbnail_url']) : null,
            'is_published' => (bool) ($data['is_published'] ?? true),
        ];
    }
}
