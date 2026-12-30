<?php

namespace App\Http\Controllers\Admin\Community;

use App\Http\Controllers\Controller;
use App\Models\CommunityCategory;
use App\Models\CommunityEvent;
use App\Models\CommunityEventMedia;
use App\Services\Community\CommunityCloudinaryService;
use App\Services\Community\CommunityEmbedService;
use App\Services\Community\CommunityPresenter;
use App\Services\Community\HomeCommunitySectionService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CommunityEventController extends Controller
{
    public function __construct(
        private readonly CommunityPresenter $presenter,
        private readonly CommunityEmbedService $embeds,
        private readonly CommunityCloudinaryService $cloudinary,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Admin/Community/EventForm', [
            'event' => null,
            'categories' => CommunityCategory::query()->active()->get(['id', 'name', 'color'])->toArray(),
            'mediaConfig' => $this->cloudinary->limitsForFrontend(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validateEvent($request);
        $payload['created_by'] = $request->user()?->id;
        $payload['updated_by'] = $request->user()?->id;

        if ($payload['status'] === CommunityEvent::STATUS_PUBLISHED && empty($payload['published_at'])) {
            $payload['published_at'] = now();
        }

        $event = CommunityEvent::create($payload);
        HomeCommunitySectionService::bumpCacheVersion();

        return redirect()
            ->route('admin.community.events.edit', $event)
            ->with('success', 'Evento creado. Ahora puedes agregar fotos o videos a su galería.');
    }

    public function edit(CommunityEvent $event): Response
    {
        $event->load(['category', 'media', 'videos']);

        return Inertia::render('Admin/Community/EventForm', [
            'event' => $this->presenter->eventDetail($event),
            'categories' => CommunityCategory::query()->active()->get(['id', 'name', 'color'])->toArray(),
            'mediaConfig' => $this->cloudinary->limitsForFrontend(),
        ]);
    }

    public function update(Request $request, CommunityEvent $event): RedirectResponse
    {
        $payload = $this->validateEvent($request, $event);
        $payload['updated_by'] = $request->user()?->id;

        if ($payload['status'] === CommunityEvent::STATUS_PUBLISHED && ! $event->published_at) {
            $payload['published_at'] = now();
        }

        $event->update($payload);
        HomeCommunitySectionService::bumpCacheVersion();

        return redirect()
            ->route('admin.community.events.edit', $event)
            ->with('success', 'Cambios del evento guardados.');
    }

    public function destroy(CommunityEvent $event): RedirectResponse
    {
        $event->delete();
        HomeCommunitySectionService::bumpCacheVersion();

        return redirect()
            ->route('admin.community.index', ['tab' => 'eventos'])
            ->with('success', 'Evento eliminado.');
    }

    public function toggleStatus(CommunityEvent $event): RedirectResponse
    {
        $nextStatus = $event->status === CommunityEvent::STATUS_PUBLISHED
            ? CommunityEvent::STATUS_DRAFT
            : CommunityEvent::STATUS_PUBLISHED;

        $event->update([
            'status' => $nextStatus,
            'published_at' => $nextStatus === CommunityEvent::STATUS_PUBLISHED && ! $event->published_at ? now() : $event->published_at,
        ]);
        HomeCommunitySectionService::bumpCacheVersion();

        return back()->with('success', $nextStatus === CommunityEvent::STATUS_PUBLISHED ? 'Evento publicado.' : 'Evento pasado a borrador.');
    }

    public function storeMedia(Request $request, CommunityEvent $event): RedirectResponse
    {
        $data = $request->validate([
            'media_type' => ['required', 'string', 'in:image,video'],
            'source' => ['required', 'string', 'in:local,cloudinary,youtube,vimeo,url'],
            'url' => ['required', 'string', 'max:1024'],
            'thumbnail_url' => ['nullable', 'string', 'max:1024'],
            'cloudinary_public_id' => ['nullable', 'string', 'max:255'],
            'cloudinary_resource_type' => ['nullable', 'string', 'max:24'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'caption' => ['nullable', 'string', 'max:255'],
        ]);

        $url = trim($data['url']);
        $embedUrl = null;
        $thumbnailUrl = ! empty($data['thumbnail_url']) ? trim($data['thumbnail_url']) : null;
        $source = $data['source'];

        if ($data['media_type'] === 'video' && in_array($source, ['youtube', 'vimeo', 'url'], true)) {
            $parsed = $this->embeds->parseVideoUrl($url);
            if (! $parsed) {
                throw ValidationException::withMessages([
                    'url' => ['Ingresa una URL válida de YouTube o Vimeo (o sube el video a Cloudinary).'],
                ]);
            }
            $source = $parsed['source'];
            $url = $parsed['url'];
            $embedUrl = $parsed['embed_url'];
            $thumbnailUrl = $thumbnailUrl ?: $parsed['thumbnail_url'];
        } else {
            if (! $this->embeds->isSafeMediaUrl($url)) {
                throw ValidationException::withMessages([
                    'url' => ['La URL del archivo no es válida.'],
                ]);
            }
        }

        if ($thumbnailUrl !== null && ! $this->embeds->isSafeMediaUrl($thumbnailUrl)) {
            throw ValidationException::withMessages([
                'thumbnail_url' => ['La URL de miniatura no es válida.'],
            ]);
        }

        CommunityEventMedia::create([
            'community_event_id' => $event->id,
            'media_type' => $data['media_type'],
            'source' => $source,
            'url' => $url,
            'embed_url' => $embedUrl,
            'thumbnail_url' => $thumbnailUrl ?: ($data['media_type'] === 'image' ? $url : null),
            'cloudinary_public_id' => $data['cloudinary_public_id'] ?? null,
            'cloudinary_resource_type' => $data['cloudinary_resource_type'] ?? null,
            'duration_seconds' => $data['duration_seconds'] ?? null,
            'caption' => $data['caption'] ?? null,
            'sort_order' => (int) $event->media()->max('sort_order') + 1,
        ]);

        return back()->with('success', 'Elemento agregado a la galería.');
    }

    public function reorderMedia(Request $request, CommunityEvent $event): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        foreach ($data['ids'] as $index => $mediaId) {
            CommunityEventMedia::query()
                ->where('community_event_id', $event->id)
                ->where('id', $mediaId)
                ->update(['sort_order' => $index + 1]);
        }

        return back()->with('success', 'Orden de galería actualizado.');
    }

    public function destroyMedia(CommunityEvent $event, CommunityEventMedia $media): RedirectResponse
    {
        abort_unless($media->community_event_id === $event->id, 404);
        $media->delete();

        return back()->with('success', 'Elemento eliminado de la galería.');
    }

    private function validateEvent(Request $request, ?CommunityEvent $existing = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['nullable', 'string', 'max:220'],
            'community_category_id' => ['nullable', 'integer', 'exists:community_categories,id'],
            'summary' => ['nullable', 'string', 'max:500'],
            'description' => ['nullable', 'string', 'max:30000'],
            'event_type' => ['required', 'string', 'in:presencial,en_linea,hibrido'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'venue_name' => ['nullable', 'string', 'max:180'],
            'address' => ['nullable', 'string', 'max:300'],
            'city' => ['nullable', 'string', 'max:120'],
            'map_url' => ['nullable', 'string', 'max:1024'],
            'online_url' => ['nullable', 'string', 'max:1024'],
            'registration_url' => ['nullable', 'string', 'max:1024'],
            'registration_label' => ['nullable', 'string', 'max:80'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'is_free' => ['boolean'],
            'price_label' => ['nullable', 'string', 'max:80'],
            'cover_image_url' => ['nullable', 'string', 'max:1024'],
            'cover_cloudinary_public_id' => ['nullable', 'string', 'max:255'],
            'status' => ['required', 'string', 'in:draft,published'],
            'is_featured' => ['boolean'],
            'seo_title' => ['nullable', 'string', 'max:200'],
            'seo_description' => ['nullable', 'string', 'max:320'],
        ]);

        // Validar URLs de forma estricta
        foreach (['map_url', 'online_url'] as $urlField) {
            if (! empty($data[$urlField]) && ! $this->embeds->isSafeHttpUrl($data[$urlField])) {
                throw ValidationException::withMessages([
                    $urlField => ['La URL debe iniciar con http:// o https://.'],
                ]);
            }
        }
        if (! empty($data['registration_url']) && ! $this->embeds->isSafeMediaUrl($data['registration_url'])) {
            throw ValidationException::withMessages([
                'registration_url' => ['Usa una ruta interna (/register) o una URL http(s) válida.'],
            ]);
        }
        if (! empty($data['cover_image_url']) && ! $this->embeds->isSafeMediaUrl($data['cover_image_url'])) {
            throw ValidationException::withMessages([
                'cover_image_url' => ['La URL de imagen de portada no es válida.'],
            ]);
        }

        $tz = ($data['timezone'] ?? null) ?: config('community.timezone', 'America/Mexico_City');
        if (! in_array($tz, timezone_identifiers_list(), true)) {
            $tz = 'America/Mexico_City';
        }

        $startsAt = Carbon::parse($data['starts_at'], $tz)->utc();
        $endsAt = ! empty($data['ends_at']) ? Carbon::parse($data['ends_at'], $tz)->utc() : null;

        $slug = $this->uniqueSlug(($data['slug'] ?? null) ?: $data['title'], $existing?->id);
        $isFree = (bool) ($data['is_free'] ?? true);

        return [
            'title' => trim($data['title']),
            'slug' => $slug,
            'community_category_id' => ($data['community_category_id'] ?? null) ?: null,
            'summary' => ! empty($data['summary']) ? trim($data['summary']) : null,
            'description' => $this->embeds->sanitizeRichText($data['description'] ?? ''),
            'event_type' => $data['event_type'],
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'timezone' => $tz,
            'venue_name' => ! empty($data['venue_name']) ? trim($data['venue_name']) : null,
            'address' => ! empty($data['address']) ? trim($data['address']) : null,
            'city' => ! empty($data['city']) ? trim($data['city']) : null,
            'map_url' => ! empty($data['map_url']) ? trim($data['map_url']) : null,
            'online_url' => ! empty($data['online_url']) ? trim($data['online_url']) : null,
            'registration_url' => ! empty($data['registration_url']) ? trim($data['registration_url']) : null,
            'registration_label' => trim((string) (($data['registration_label'] ?? null) ?: 'Registrarme')),
            'capacity' => ($data['capacity'] ?? null) ?: null,
            'is_free' => $isFree,
            'price_label' => $isFree ? 'Gratuito' : (! empty($data['price_label']) ? trim($data['price_label']) : null),
            'cover_image_url' => ! empty($data['cover_image_url']) ? trim($data['cover_image_url']) : null,
            'cover_cloudinary_public_id' => ($data['cover_cloudinary_public_id'] ?? null) ?: null,
            'status' => $data['status'],
            'is_featured' => (bool) ($data['is_featured'] ?? false),
            'seo_title' => ! empty($data['seo_title']) ? trim($data['seo_title']) : null,
            'seo_description' => ! empty($data['seo_description']) ? trim($data['seo_description']) : null,
        ];
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source) ?: 'evento';
        $slug = $base;
        $n = 2;

        while (CommunityEvent::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        return $slug;
    }
}
