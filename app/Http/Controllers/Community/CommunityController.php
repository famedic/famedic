<?php

namespace App\Http\Controllers\Community;

use App\Http\Controllers\Controller;
use App\Models\CommunityCategory;
use App\Models\CommunityEvent;
use App\Models\CommunitySocialPost;
use App\Models\CommunityVideo;
use App\Services\Community\CommunityEmbedService;
use App\Services\Community\CommunityPresenter;
use App\Services\Community\CommunitySettingsService;
use App\Services\HomePageContentService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class CommunityController extends Controller
{
    public function __construct(
        private readonly CommunityPresenter $presenter,
        private readonly CommunitySettingsService $settings,
        private readonly CommunityEmbedService $embeds,
        private readonly HomePageContentService $homeContent,
    ) {}

    public function index(): InertiaResponse
    {
        $upcoming = CommunityEvent::query()
            ->with(['category'])
            ->withCount('media')
            ->published()
            ->upcoming()
            ->orderByDesc('is_featured')
            ->orderBy('starts_at')
            ->limit(6)
            ->get()
            ->map(fn (CommunityEvent $e) => $this->presenter->eventCard($e))
            ->values()
            ->all();

        $past = CommunityEvent::query()
            ->with(['category'])
            ->withCount('media')
            ->published()
            ->past()
            ->orderByDesc('starts_at')
            ->limit(6)
            ->get()
            ->map(fn (CommunityEvent $e) => $this->presenter->eventCard($e))
            ->values()
            ->all();

        $videos = CommunityVideo::query()
            ->with(['category', 'event'])
            ->published()
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->limit(6)
            ->get()
            ->map(fn (CommunityVideo $v) => $this->presenter->video($v))
            ->values()
            ->all();

        $socialPosts = CommunitySocialPost::query()
            ->published()
            ->limit(9)
            ->get()
            ->map(fn (CommunitySocialPost $p) => $this->presenter->socialPost($p))
            ->values()
            ->all();

        $settings = $this->settings->get();

        return Inertia::render('Community/Index', [
            'settings' => $settings,
            'upcomingEvents' => $upcoming,
            'pastEvents' => $past,
            'videos' => $videos,
            'socialPosts' => $socialPosts,
            'counts' => [
                'upcoming' => CommunityEvent::query()->published()->upcoming()->count(),
                'past' => CommunityEvent::query()->published()->past()->count(),
                'videos' => CommunityVideo::query()->published()->count(),
            ],
            'homeShell' => $this->homeShell(),
            'seo' => [
                'title' => 'Comunidad Famedic | Eventos, Pláticas y Videos de Salud',
                'description' => $settings['hero_subtitle'] ?? 'Eventos, pláticas, videos y redes sociales de la Comunidad Famedic.',
                'url' => route('community.index'),
                'image' => $upcoming[0]['cover_image_url'] ?? '/images/home-redesign/stack-5.webp',
            ],
        ]);
    }

    public function events(Request $request): InertiaResponse
    {
        $tab = $request->query('tab') === 'pasados' ? 'pasados' : 'proximos';
        $categorySlug = trim((string) $request->query('categoria', ''));

        $query = CommunityEvent::query()
            ->with(['category'])
            ->withCount('media')
            ->published();

        if ($tab === 'pasados') {
            $query->past()->orderByDesc('starts_at');
        } else {
            $query->upcoming()->orderBy('starts_at');
        }

        if ($categorySlug !== '') {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        $paginated = $query->paginate((int) config('community.per_page', 9))->withQueryString();
        $paginated->setCollection(
            $paginated->getCollection()->map(fn (CommunityEvent $e) => $this->presenter->eventCard($e))
        );

        $categories = CommunityCategory::query()
            ->active()
            ->get(['id', 'name', 'slug', 'color'])
            ->toArray();

        return Inertia::render('Community/Events', [
            'tab' => $tab,
            'activeCategory' => $categorySlug,
            'categories' => $categories,
            'events' => $paginated,
            'counts' => [
                'upcoming' => CommunityEvent::query()->published()->upcoming()->count(),
                'past' => CommunityEvent::query()->published()->past()->count(),
            ],
            'settings' => $this->settings->get(),
            'homeShell' => $this->homeShell(),
            'seo' => [
                'title' => ($tab === 'pasados' ? 'Eventos Pasados' : 'Próximos Eventos').' | Comunidad Famedic',
                'description' => 'Consulta el calendario de eventos próximos y pasados de la Comunidad Famedic.',
                'url' => route('community.events.index', array_filter(['tab' => $tab, 'categoria' => $categorySlug ?: null])),
                'image' => '/images/home-redesign/stack-7.webp',
            ],
        ]);
    }

    public function showEvent(string $slug): InertiaResponse
    {
        $event = CommunityEvent::query()
            ->with([
                'category',
                'media',
                'videos' => fn ($q) => $q->published()->orderBy('sort_order')->orderByDesc('id'),
            ])
            ->where('slug', $slug)
            ->first();

        abort_if(! $event || ! $event->isPubliclyVisible(), 404);

        $related = CommunityEvent::query()
            ->with(['category'])
            ->withCount('media')
            ->published()
            ->where('id', '!=', $event->id)
            ->orderByDesc('starts_at')
            ->limit(3)
            ->get()
            ->map(fn (CommunityEvent $e) => $this->presenter->eventCard($e))
            ->values()
            ->all();

        $detail = $this->presenter->eventDetail($event);

        return Inertia::render('Community/EventShow', [
            'event' => $detail,
            'relatedEvents' => $related,
            'settings' => $this->settings->get(),
            'homeShell' => $this->homeShell(),
            'seo' => [
                'title' => $detail['seo_title'],
                'description' => $detail['seo_description'],
                'url' => route('community.events.show', $event->slug),
                'image' => $detail['cover_image_url'] ?: '/images/home-redesign/stack-7.webp',
            ],
        ]);
    }

    public function downloadIcs(string $slug): Response
    {
        $event = CommunityEvent::query()->where('slug', $slug)->first();
        abort_if(! $event || ! $event->isPubliclyVisible(), 404);

        $ics = $this->embeds->generateIcs($event);
        $filename = preg_replace('/[^a-z0-9-]+/', '-', strtolower($event->slug)).'.ics';

        return response($ics, 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function videos(Request $request): InertiaResponse
    {
        $categorySlug = trim((string) $request->query('categoria', ''));

        $query = CommunityVideo::query()
            ->with(['category', 'event'])
            ->published()
            ->orderByDesc('is_featured')
            ->orderBy('sort_order')
            ->orderByDesc('id');

        if ($categorySlug !== '') {
            $query->whereHas('category', fn ($q) => $q->where('slug', $categorySlug));
        }

        $paginated = $query->paginate((int) config('community.per_page', 9))->withQueryString();
        $paginated->setCollection(
            $paginated->getCollection()->map(fn (CommunityVideo $v) => $this->presenter->video($v))
        );

        $categories = CommunityCategory::query()
            ->active()
            ->get(['id', 'name', 'slug', 'color'])
            ->toArray();

        return Inertia::render('Community/Videos', [
            'activeCategory' => $categorySlug,
            'categories' => $categories,
            'videos' => $paginated,
            'settings' => $this->settings->get(),
            'homeShell' => $this->homeShell(),
            'seo' => [
                'title' => 'Videos y Pláticas | Comunidad Famedic',
                'description' => 'Pláticas médicas, consejos de prevención y videos de la Comunidad Famedic.',
                'url' => route('community.videos.index'),
                'image' => '/images/home-redesign/stack-5.webp',
            ],
        ]);
    }

    private function homeShell(): array
    {
        $payload = $this->homeContent->getPublicPayload();

        return [
            'header' => $payload['sections']['header']['content'] ?? [],
            'footer' => $payload['sections']['footer']['content'] ?? [],
        ];
    }
}
