<?php

namespace App\Http\Controllers\Admin\Community;

use App\Http\Controllers\Controller;
use App\Models\CommunityCategory;
use App\Models\CommunityEvent;
use App\Models\CommunitySocialPost;
use App\Models\CommunityVideo;
use App\Services\Community\CommunityCloudinaryService;
use App\Services\Community\CommunityEmbedService;
use App\Services\Community\CommunityPresenter;
use App\Services\Community\CommunitySettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CommunityAdminController extends Controller
{
    public function __construct(
        private readonly CommunityPresenter $presenter,
        private readonly CommunitySettingsService $settings,
        private readonly CommunityCloudinaryService $cloudinary,
        private readonly CommunityEmbedService $embeds,
    ) {}

    public function index(Request $request): Response
    {
        $tab = in_array($request->query('tab'), ['eventos', 'videos', 'redes', 'ajustes'], true)
            ? (string) $request->query('tab')
            : 'eventos';

        $eventFilter = in_array($request->query('filtro'), ['todos', 'proximos', 'pasados', 'borradores'], true)
            ? (string) $request->query('filtro')
            : 'todos';

        $eventsQuery = CommunityEvent::query()
            ->with(['category'])
            ->withCount('media');

        if ($eventFilter === 'proximos') {
            $eventsQuery->published()->upcoming()->orderBy('starts_at');
        } elseif ($eventFilter === 'pasados') {
            $eventsQuery->published()->past()->orderByDesc('starts_at');
        } elseif ($eventFilter === 'borradores') {
            $eventsQuery->draft()->orderByDesc('updated_at');
        } else {
            $eventsQuery->orderByDesc('starts_at');
        }

        $events = $eventsQuery->get()->map(fn (CommunityEvent $e) => $this->presenter->eventCard($e))->values()->all();

        $videos = CommunityVideo::query()
            ->with(['category', 'event'])
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CommunityVideo $v) => $this->presenter->video($v))
            ->values()
            ->all();

        $socialPosts = CommunitySocialPost::query()
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->get()
            ->map(fn (CommunitySocialPost $p) => $this->presenter->socialPost($p))
            ->values()
            ->all();

        $categories = CommunityCategory::query()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->toArray();

        $eventOptions = CommunityEvent::query()
            ->orderByDesc('starts_at')
            ->get(['id', 'title', 'starts_at'])
            ->map(fn (CommunityEvent $e) => [
                'id' => $e->id,
                'title' => $e->title,
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/Community/Index', [
            'activeTab' => $tab,
            'eventFilter' => $eventFilter,
            'events' => $events,
            'videos' => $videos,
            'socialPosts' => $socialPosts,
            'categories' => $categories,
            'eventOptions' => $eventOptions,
            'settings' => $this->settings->get(),
            'mediaConfig' => $this->cloudinary->limitsForFrontend(),
            'counts' => [
                'all_events' => CommunityEvent::query()->count(),
                'upcoming' => CommunityEvent::query()->published()->upcoming()->count(),
                'past' => CommunityEvent::query()->published()->past()->count(),
                'drafts' => CommunityEvent::query()->draft()->count(),
                'videos' => CommunityVideo::query()->count(),
                'social' => CommunitySocialPost::query()->count(),
            ],
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'hero_badge' => ['required', 'string', 'max:80'],
            'hero_title' => ['required', 'string', 'max:200'],
            'hero_subtitle' => ['required', 'string', 'max:500'],
            'join_cta_label' => ['required', 'string', 'max:80'],
            'join_cta_url' => ['required', 'string', 'max:500'],
            'upcoming_heading' => ['required', 'string', 'max:120'],
            'upcoming_subtitle' => ['nullable', 'string', 'max:300'],
            'past_heading' => ['required', 'string', 'max:120'],
            'past_subtitle' => ['nullable', 'string', 'max:300'],
            'videos_heading' => ['required', 'string', 'max:120'],
            'videos_subtitle' => ['nullable', 'string', 'max:300'],
            'social_heading' => ['required', 'string', 'max:120'],
            'social_subtitle' => ['nullable', 'string', 'max:300'],
            'social_profiles' => ['nullable', 'array', 'max:10'],
            'social_profiles.*.platform' => ['required', 'string', 'in:instagram,facebook,tiktok,linkedin,x,youtube,other'],
            'social_profiles.*.label' => ['required', 'string', 'max:60'],
            'social_profiles.*.handle' => ['nullable', 'string', 'max:80'],
            'social_profiles.*.url' => ['required', 'string', 'max:1024'],
        ]);

        if (! $this->embeds->isSafeMediaUrl($data['join_cta_url'])) {
            throw ValidationException::withMessages([
                'join_cta_url' => ['Usa una ruta interna (/register) o una URL http(s) válida.'],
            ]);
        }

        foreach (($data['social_profiles'] ?? []) as $idx => $profile) {
            if (! $this->embeds->isSafeHttpUrl($profile['url'])) {
                throw ValidationException::withMessages([
                    "social_profiles.{$idx}.url" => ['La URL de red social debe iniciar con http:// o https://.'],
                ]);
            }
        }

        $this->settings->save($data);

        return redirect()
            ->route('admin.community.index', ['tab' => 'ajustes'])
            ->with('success', 'Ajustes de Comunidad guardados.');
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'color' => ['nullable', 'string', 'max:32'],
        ]);

        $slug = Str::slug($data['name']) ?: 'categoria';
        $base = $slug;
        $n = 2;
        while (CommunityCategory::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$n}";
            $n++;
        }

        CommunityCategory::create([
            'name' => trim($data['name']),
            'slug' => $slug,
            'color' => $data['color'] ?: '#2A9BD8',
            'sort_order' => (int) CommunityCategory::query()->max('sort_order') + 1,
            'is_active' => true,
        ]);

        return back()->with('success', 'Categoría creada.');
    }

    public function destroyCategory(CommunityCategory $category): RedirectResponse
    {
        $category->delete();

        return back()->with('success', 'Categoría eliminada.');
    }
}
