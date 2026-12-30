<?php

namespace App\Services\Community;

use App\Models\CommunityEvent;
use App\Models\CommunityEventMedia;
use App\Models\CommunitySocialPost;
use App\Models\CommunityVideo;

class CommunityPresenter
{
    public function __construct(private readonly CommunityEmbedService $embeds) {}

    public function eventCard(CommunityEvent $event): array
    {
        $tz = $event->timezone ?: config('community.timezone', 'America/Mexico_City');
        $startsLocal = $event->starts_at?->copy()->timezone($tz)->locale('es');
        $endsLocal = $event->ends_at?->copy()->timezone($tz)->locale('es');

        $dateLabel = $startsLocal ? $startsLocal->isoFormat('D [de] MMMM, YYYY') : '';
        $shortDate = $startsLocal ? $startsLocal->isoFormat('D MMM YYYY') : '';
        $timeLabel = $startsLocal ? $startsLocal->format('H:i') : '';
        if ($endsLocal) {
            $timeLabel .= ' – '.$endsLocal->format('H:i');
        }
        if ($timeLabel !== '') {
            $timeLabel .= ' h (CDMX)';
        }

        return [
            'id' => $event->id,
            'title' => $event->title,
            'slug' => $event->slug,
            'summary' => $event->summary,
            'event_type' => $event->event_type,
            'event_type_label' => CommunityEvent::typeLabel($event->event_type),
            'starts_at' => $event->starts_at?->toIso8601String(),
            'ends_at' => $event->ends_at?->toIso8601String(),
            'starts_at_input' => $startsLocal?->format('Y-m-d\TH:i'),
            'ends_at_input' => $endsLocal?->format('Y-m-d\TH:i'),
            'timezone' => $tz,
            'date_label' => $dateLabel,
            'short_date' => $shortDate,
            'day_number' => $startsLocal?->format('d') ?? '',
            'month_short' => $startsLocal ? mb_strtoupper($startsLocal->isoFormat('MMM')) : '',
            'time_label' => $timeLabel,
            'venue_name' => $event->venue_name,
            'address' => $event->address,
            'city' => $event->city,
            'location_label' => $this->locationLabel($event),
            'is_free' => (bool) $event->is_free,
            'price_label' => $event->is_free ? 'Gratuito' : ($event->price_label ?: 'Con costo'),
            'cover_image_url' => $event->cover_image_url,
            'status' => $event->status,
            'is_featured' => (bool) $event->is_featured,
            'is_upcoming' => $event->isUpcoming(),
            'is_past' => $event->isPast(),
            'registration_url' => $event->registration_url,
            'registration_label' => $event->registration_label ?: 'Registrarme',
            'media_count' => $event->relationLoaded('media') ? $event->media->count() : ($event->media_count ?? 0),
            'category' => $event->category ? [
                'id' => $event->category->id,
                'name' => $event->category->name,
                'slug' => $event->category->slug,
                'color' => $event->category->color,
            ] : null,
            'url' => route('community.events.show', $event->slug),
        ];
    }

    public function eventDetail(CommunityEvent $event): array
    {
        return [
            ...$this->eventCard($event),
            'description' => $event->description,
            'map_url' => $event->map_url,
            'online_url' => $event->online_url,
            'capacity' => $event->capacity,
            'published_at' => $event->published_at?->toIso8601String(),
            'seo_title' => $event->seo_title ?: $event->title.' | Comunidad Famedic',
            'seo_description' => $event->seo_description ?: ($event->summary ?: 'Evento de la comunidad Famedic.'),
            'ics_url' => route('community.events.ics', $event->slug),
            'google_calendar_url' => $this->embeds->googleCalendarUrl($event),
            'media' => $event->media->map(fn (CommunityEventMedia $m) => $this->eventMedia($m))->values()->all(),
            'videos' => $event->videos->map(fn (CommunityVideo $v) => $this->video($v))->values()->all(),
        ];
    }

    public function eventMedia(CommunityEventMedia $m): array
    {
        return [
            'id' => $m->id,
            'media_type' => $m->media_type,
            'source' => $m->source,
            'url' => $m->url,
            'embed_url' => $m->embed_url,
            'thumbnail_url' => $m->thumbnail_url ?: ($m->media_type === 'image' ? $m->url : null),
            'cloudinary_public_id' => $m->cloudinary_public_id,
            'duration_seconds' => $m->duration_seconds,
            'duration_label' => $this->formatDuration($m->duration_seconds),
            'caption' => $m->caption,
            'sort_order' => $m->sort_order,
        ];
    }

    public function video(CommunityVideo $v): array
    {
        return [
            'id' => $v->id,
            'title' => $v->title,
            'slug' => $v->slug,
            'description' => $v->description,
            'source' => $v->source,
            'source_label' => match ($v->source) {
                'cloudinary' => 'Video Famedic',
                'vimeo' => 'Vimeo',
                default => 'YouTube',
            },
            'url' => $v->url,
            'embed_url' => $v->embed_url,
            'thumbnail_url' => $v->thumbnail_url,
            'cloudinary_public_id' => $v->cloudinary_public_id,
            'duration_seconds' => $v->duration_seconds,
            'duration_label' => $this->formatDuration($v->duration_seconds),
            'is_featured' => (bool) $v->is_featured,
            'is_published' => (bool) $v->is_published,
            'sort_order' => $v->sort_order,
            'community_category_id' => $v->community_category_id,
            'community_event_id' => $v->community_event_id,
            'category' => $v->relationLoaded('category') && $v->category ? [
                'id' => $v->category->id,
                'name' => $v->category->name,
                'slug' => $v->category->slug,
                'color' => $v->category->color,
            ] : null,
            'event' => $v->relationLoaded('event') && $v->event ? [
                'id' => $v->event->id,
                'title' => $v->event->title,
                'slug' => $v->event->slug,
                'url' => route('community.events.show', $v->event->slug),
            ] : null,
        ];
    }

    public function socialPost(CommunitySocialPost $post): array
    {
        return [
            'id' => $post->id,
            'platform' => $post->platform,
            'platform_label' => CommunitySocialPost::platformLabel($post->platform),
            'title' => $post->title,
            'url' => $post->url,
            'embed_url' => $post->embed_url,
            'caption' => $post->caption,
            'thumbnail_url' => $post->thumbnail_url,
            'is_published' => (bool) $post->is_published,
            'sort_order' => $post->sort_order,
        ];
    }

    private function locationLabel(CommunityEvent $event): string
    {
        if ($event->event_type === CommunityEvent::TYPE_EN_LINEA) {
            return 'En línea';
        }

        $parts = array_filter([$event->venue_name, $event->city]);
        if ($parts !== []) {
            return implode(' · ', $parts);
        }

        return CommunityEvent::typeLabel($event->event_type);
    }

    private function formatDuration(?int $seconds): ?string
    {
        if (! $seconds || $seconds <= 0) {
            return null;
        }
        $mins = intdiv($seconds, 60);
        $secs = $seconds % 60;

        return sprintf('%d:%02d', $mins, $secs);
    }
}
