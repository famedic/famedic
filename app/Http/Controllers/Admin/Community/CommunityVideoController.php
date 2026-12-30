<?php

namespace App\Http\Controllers\Admin\Community;

use App\Http\Controllers\Controller;
use App\Models\CommunityVideo;
use App\Services\Community\CommunityEmbedService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CommunityVideoController extends Controller
{
    public function __construct(private readonly CommunityEmbedService $embeds) {}

    public function previewUrl(Request $request): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:1024'],
        ]);

        $parsed = $this->embeds->parseVideoUrl($data['url']);
        if (! $parsed) {
            return response()->json([
                'message' => 'Solo se admiten enlaces válidos de YouTube o Vimeo.',
            ], 422);
        }

        return response()->json($parsed);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validateVideo($request);
        $payload['sort_order'] = (int) CommunityVideo::query()->max('sort_order') + 1;

        CommunityVideo::create($payload);

        return redirect()
            ->route('admin.community.index', ['tab' => 'videos'])
            ->with('success', 'Video agregado a Comunidad.');
    }

    public function update(Request $request, CommunityVideo $video): RedirectResponse
    {
        $payload = $this->validateVideo($request, $video);
        $video->update($payload);

        return redirect()
            ->route('admin.community.index', ['tab' => 'videos'])
            ->with('success', 'Video actualizado.');
    }

    public function destroy(CommunityVideo $video): RedirectResponse
    {
        $video->delete();

        return redirect()
            ->route('admin.community.index', ['tab' => 'videos'])
            ->with('success', 'Video eliminado.');
    }

    public function togglePublish(CommunityVideo $video): RedirectResponse
    {
        $video->update([
            'is_published' => ! $video->is_published,
            'published_at' => ! $video->is_published && ! $video->published_at ? now() : $video->published_at,
        ]);

        return back()->with('success', $video->is_published ? 'Video visible en Comunidad.' : 'Video oculto.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        foreach ($data['ids'] as $index => $id) {
            CommunityVideo::query()->where('id', $id)->update(['sort_order' => $index + 1]);
        }

        return back()->with('success', 'Orden de videos actualizado.');
    }

    private function validateVideo(Request $request, ?CommunityVideo $existing = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'source' => ['required', 'string', 'in:cloudinary,youtube,vimeo'],
            'url' => ['required', 'string', 'max:1024'],
            'thumbnail_url' => ['nullable', 'string', 'max:1024'],
            'cloudinary_public_id' => ['nullable', 'string', 'max:255'],
            'cloudinary_resource_type' => ['nullable', 'string', 'max:24'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'community_category_id' => ['nullable', 'integer', 'exists:community_categories,id'],
            'community_event_id' => ['nullable', 'integer', 'exists:community_events,id'],
            'is_featured' => ['boolean'],
            'is_published' => ['boolean'],
        ]);

        $source = $data['source'];
        $url = trim($data['url']);
        $embedUrl = null;
        $thumbnailUrl = ! empty($data['thumbnail_url']) ? trim($data['thumbnail_url']) : null;

        if (in_array($source, ['youtube', 'vimeo'], true)) {
            $parsed = $this->embeds->parseVideoUrl($url);
            if (! $parsed) {
                throw ValidationException::withMessages([
                    'url' => ['Pega un enlace válido de YouTube o Vimeo.'],
                ]);
            }
            $source = $parsed['source'];
            $url = $parsed['url'];
            $embedUrl = $parsed['embed_url'];
            $thumbnailUrl = $thumbnailUrl ?: $parsed['thumbnail_url'];
        } else {
            if (! $this->embeds->isSafeHttpUrl($url)) {
                throw ValidationException::withMessages([
                    'url' => ['La URL del video de Cloudinary no es válida.'],
                ]);
            }
        }

        if ($thumbnailUrl !== null && ! $this->embeds->isSafeMediaUrl($thumbnailUrl)) {
            throw ValidationException::withMessages([
                'thumbnail_url' => ['La URL de la miniatura no es válida.'],
            ]);
        }

        $base = Str::slug($data['title']) ?: 'video';
        $slug = $existing ? $existing->slug : $base;
        if (! $existing) {
            $n = 2;
            while (CommunityVideo::query()->where('slug', $slug)->exists()) {
                $slug = "{$base}-{$n}";
                $n++;
            }
        }

        $isPublished = (bool) ($data['is_published'] ?? true);

        return [
            'title' => trim($data['title']),
            'slug' => $slug,
            'description' => ! empty($data['description']) ? trim($data['description']) : null,
            'source' => $source,
            'url' => $url,
            'embed_url' => $embedUrl,
            'thumbnail_url' => $thumbnailUrl,
            'cloudinary_public_id' => $source === 'cloudinary' ? ($data['cloudinary_public_id'] ?? null) : null,
            'cloudinary_resource_type' => $source === 'cloudinary' ? ($data['cloudinary_resource_type'] ?? 'video') : null,
            'duration_seconds' => $data['duration_seconds'] ?? null,
            'community_category_id' => ($data['community_category_id'] ?? null) ?: null,
            'community_event_id' => ($data['community_event_id'] ?? null) ?: null,
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'is_published' => $isPublished,
            'published_at' => $isPublished ? ($existing?->published_at ?? now()) : $existing?->published_at,
        ];
    }
}
