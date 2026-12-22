<?php

namespace App\Http\Controllers\Admin\Blog;

use App\Http\Controllers\Controller;
use App\Models\BlogMedia;
use App\Services\Blog\BlogMediaService;
use App\Support\Blog\BlogAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Biblioteca de imágenes recientes del blog para reutilizar en los editores.
 * Misma regla que al guardar: la administración del blog ve todas; un escritor
 * sólo las que subió.
 */
class BlogMediaLibraryController extends Controller
{
    public function __construct(private readonly BlogMediaService $media) {}

    public function __invoke(Request $request): JsonResponse
    {
        $this->authorize('create', BlogMedia::class);

        $search = trim((string) $request->query('q', ''));

        $items = BlogMedia::query()
            ->ready()
            ->where('kind', 'image')
            ->when(! BlogAccess::canManageAll($request->user()), fn ($query) => $query->where('uploaded_by_administrator_id', $request->user()->administrator?->id ?? 0))
            ->when($search !== '', fn ($query) => $query->where('original_filename', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], mb_substr($search, 0, 100)).'%'))
            ->latest('id')
            ->limit(40)
            ->get()
            ->map(fn (BlogMedia $media) => $this->media->presentForEditor($media))
            ->filter(fn (?array $item) => $item && $item['url'])
            ->values();

        return response()->json(['media' => $items]);
    }
}
