<?php

namespace App\Services\Community;

use App\Models\CommunityEvent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Resuelve el siguiente evento próximo publicado para el bloque "Próximos eventos"
 * de la sección "Únete a la Comunidad" en el Home, con respaldo al modo manual.
 */
class HomeCommunitySectionService
{
    public const CACHE_VERSION_KEY = 'home_community_next_event_version';
    private const CACHE_TTL_SECONDS = 300;

    public function __construct(private readonly CommunityPresenter $presenter) {}

    public function resolve(array $sectionContent): ?array
    {
        $source = ($sectionContent['events_source'] ?? 'auto') === 'manual' ? 'manual' : 'auto';
        if ($source === 'manual') {
            return null;
        }

        try {
            if (! Schema::hasTable('community_events')) {
                return null;
            }

            $version = (int) Cache::get(self::CACHE_VERSION_KEY, 1);
            $cacheKey = "home_community_next_event:v{$version}";

            return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, function () {
                $event = CommunityEvent::query()
                    ->with('category')
                    ->published()
                    ->upcoming()
                    ->orderBy('starts_at')
                    ->first();

                if (! $event) {
                    return null;
                }

                $card = $this->presenter->eventCard($event);

                return [
                    'id' => $card['id'],
                    'title' => $card['title'],
                    'slug' => $card['slug'],
                    'short_date' => $card['short_date'],
                    'date_label' => $card['date_label'],
                    'time_label' => $card['time_label'],
                    'location_label' => $card['location_label'],
                    'event_type_label' => $card['event_type_label'],
                    'image' => $card['cover_image_url'],
                    'url' => $card['url'],
                ];
            });
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    public function adminPreview(): array
    {
        try {
            if (! Schema::hasTable('community_events')) {
                return ['upcoming_count' => 0, 'next_event' => null];
            }

            $upcomingCount = CommunityEvent::query()->published()->upcoming()->count();
            $next = $this->resolve(['events_source' => 'auto']);

            return [
                'upcoming_count' => $upcomingCount,
                'next_event' => $next,
            ];
        } catch (Throwable $e) {
            report($e);

            return ['upcoming_count' => 0, 'next_event' => null];
        }
    }

    public static function bumpCacheVersion(): void
    {
        try {
            if (! Cache::has(self::CACHE_VERSION_KEY)) {
                Cache::forever(self::CACHE_VERSION_KEY, 2);

                return;
            }
            Cache::increment(self::CACHE_VERSION_KEY);
        } catch (Throwable $e) {
            // La caché expira automáticamente.
        }
    }
}
