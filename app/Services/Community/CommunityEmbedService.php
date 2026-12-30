<?php

namespace App\Services\Community;

use App\Models\CommunityEvent;
use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Validación estricta de URLs, parseo de embeds (YouTube, Vimeo, redes sociales),
 * sanitización de texto enriquecido y generación de enlaces/archivos de calendario.
 */
class CommunityEmbedService
{
    private const YOUTUBE_HOSTS = [
        'youtube.com',
        'www.youtube.com',
        'm.youtube.com',
        'youtu.be',
        'www.youtu.be',
        'youtube-nocookie.com',
        'www.youtube-nocookie.com',
    ];

    private const VIMEO_HOSTS = [
        'vimeo.com',
        'www.vimeo.com',
        'player.vimeo.com',
    ];

    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u',
        'ul', 'ol', 'li', 'h2', 'h3', 'h4', 'blockquote', 'a',
    ];

    public function isSafeHttpUrl(?string $url): bool
    {
        return $this->parseHttpUrl(trim((string) $url)) !== null;
    }

    public function isSafeMediaUrl(?string $url): bool
    {
        $url = trim((string) $url);
        if ($url === '' || strlen($url) > 1024) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return ! str_starts_with($url, '//')
                && ! str_contains($url, '..')
                && ! preg_match('/[\s\x00-\x1F\x7F\\\\]/', $url);
        }

        return $this->isSafeHttpUrl($url);
    }

    /**
     * Parsea enlaces de YouTube o Vimeo y devuelve URL canónica, embed seguro y miniatura.
     *
     * @return array{source:string,provider_label:string,id:string,url:string,embed_url:string,thumbnail_url:?string}|null
     */
    public function parseVideoUrl(?string $url): ?array
    {
        $parts = $this->parseHttpUrl(trim((string) $url));
        if (! $parts) {
            return null;
        }

        [$host, $path, $query] = $parts;

        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            $id = null;
            if (str_contains($host, 'youtu.be')) {
                if (preg_match('#^/([A-Za-z0-9_-]{11})/?$#', $path, $m)) {
                    $id = $m[1];
                }
            } elseif (preg_match('#^/(?:shorts|embed|live|v)/([A-Za-z0-9_-]{11})/?$#', $path, $m)) {
                $id = $m[1];
            } elseif (preg_match('#^/watch/?$#', $path) && isset($query['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $query['v'])) {
                $id = (string) $query['v'];
            }

            if (! $id) {
                return null;
            }

            return [
                'source' => 'youtube',
                'provider_label' => 'YouTube',
                'id' => $id,
                'url' => "https://www.youtube.com/watch?v={$id}",
                'embed_url' => "https://www.youtube-nocookie.com/embed/{$id}?rel=0",
                'thumbnail_url' => "https://i.ytimg.com/vi/{$id}/hqdefault.jpg",
            ];
        }

        if (in_array($host, self::VIMEO_HOSTS, true)) {
            $id = null;
            if (preg_match('#^/(?:video/|channels/[A-Za-z0-9_-]+/|groups/[A-Za-z0-9_-]+/videos/)?(\d{6,14})/?$#', $path, $m)) {
                $id = $m[1];
            }

            if (! $id) {
                return null;
            }

            return [
                'source' => 'vimeo',
                'provider_label' => 'Vimeo',
                'id' => $id,
                'url' => "https://vimeo.com/{$id}",
                'embed_url' => "https://player.vimeo.com/video/{$id}?dnt=1",
                'thumbnail_url' => null,
            ];
        }

        return null;
    }

    /**
     * Auto-detecta la plataforma de una URL de red social y genera embed_url sólo
     * para dominios explícitamente permitidos.
     *
     * @return array{platform:string,platform_label:string,url:string,embed_url:?string}|null
     */
    public function parseSocialUrl(?string $url): ?array
    {
        $raw = trim((string) $url);
        $parts = $this->parseHttpUrl($raw);
        if (! $parts) {
            return null;
        }

        [$host, $path, $query] = $parts;
        $embedsEnabled = (bool) config('community.social_embeds_enabled', true);

        // Instagram
        if (in_array($host, ['instagram.com', 'www.instagram.com'], true)) {
            $embed = null;
            $canonical = $raw;
            if (preg_match('#^/(?:[A-Za-z0-9_.]+/)?(p|reel|reels|tv)/([A-Za-z0-9_-]{5,40})/?$#', $path, $m)) {
                $type = $m[1] === 'reels' ? 'reel' : $m[1];
                $canonical = "https://www.instagram.com/{$type}/{$m[2]}/";
                $embed = $embedsEnabled ? $canonical.'embed/' : null;
            }

            return [
                'platform' => 'instagram',
                'platform_label' => 'Instagram',
                'url' => $canonical,
                'embed_url' => $embed,
            ];
        }

        // TikTok
        if (in_array($host, ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com', 'vm.tiktok.com', 'vt.tiktok.com'], true)) {
            $embed = null;
            $canonical = $raw;
            if (preg_match('#^/@([A-Za-z0-9_.]{1,40})/video/(\d{5,25})/?$#', $path, $m)) {
                $canonical = "https://www.tiktok.com/@{$m[1]}/video/{$m[2]}";
                $embed = $embedsEnabled ? "https://www.tiktok.com/embed/v2/{$m[2]}" : null;
            }

            return [
                'platform' => 'tiktok',
                'platform_label' => 'TikTok',
                'url' => $canonical,
                'embed_url' => $embed,
            ];
        }

        // Facebook
        if (in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com', 'fb.watch'], true)) {
            $embed = null;
            $canonical = $raw;
            if ($host !== 'fb.watch') {
                $base = 'https://www.facebook.com';
                $plugin = null;
                if (preg_match('#^/([A-Za-z0-9.\-]{1,80})/posts/([A-Za-z0-9]{1,60})/?$#', $path, $m)) {
                    $canonical = "{$base}/{$m[1]}/posts/{$m[2]}";
                    $plugin = 'post';
                } elseif (preg_match('#^/([A-Za-z0-9.\-]{1,80})/videos/(?:[A-Za-z0-9.\-]{1,80}/)?(\d{5,25})/?$#', $path, $m)) {
                    $canonical = "{$base}/{$m[1]}/videos/{$m[2]}";
                    $plugin = 'video';
                } elseif (preg_match('#^/reel/(\d{5,25})/?$#', $path, $m)) {
                    $canonical = "{$base}/reel/{$m[1]}";
                    $plugin = 'video';
                } elseif (preg_match('#^/watch/?$#', $path) && isset($query['v']) && preg_match('/^\d{5,25}$/', (string) $query['v'])) {
                    $canonical = "{$base}/watch/?v={$query['v']}";
                    $plugin = 'video';
                }
                if ($embedsEnabled && $plugin) {
                    $embed = "{$base}/plugins/{$plugin}.php?href=".rawurlencode($canonical).'&show_text=true&width=500';
                }
            }

            return [
                'platform' => 'facebook',
                'platform_label' => 'Facebook',
                'url' => $canonical,
                'embed_url' => $embed,
            ];
        }

        // LinkedIn
        if (in_array($host, ['linkedin.com', 'www.linkedin.com', 'm.linkedin.com'], true)) {
            $embed = null;
            if ($embedsEnabled && preg_match('#^/embed/feed/update/(urn:li:(?:share|ugcPost|activity):\d+)/?$#', $path, $m)) {
                $embed = "https://www.linkedin.com/embed/feed/update/{$m[1]}";
            }

            return [
                'platform' => 'linkedin',
                'platform_label' => 'LinkedIn',
                'url' => $raw,
                'embed_url' => $embed,
            ];
        }

        // X / Twitter
        if (in_array($host, ['x.com', 'www.x.com', 'twitter.com', 'www.twitter.com', 'mobile.twitter.com'], true)) {
            return [
                'platform' => 'x',
                'platform_label' => 'X (Twitter)',
                'url' => $raw,
                'embed_url' => null,
            ];
        }

        // YouTube
        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            $video = $this->parseVideoUrl($raw);

            return [
                'platform' => 'youtube',
                'platform_label' => 'YouTube',
                'url' => $video['url'] ?? $raw,
                'embed_url' => $embedsEnabled ? ($video['embed_url'] ?? null) : null,
            ];
        }

        return [
            'platform' => 'other',
            'platform_label' => 'Red social',
            'url' => $raw,
            'embed_url' => null,
        ];
    }

    /**
     * Sanitiza HTML de descripción de eventos con lista blanca estricta de etiquetas y atributos.
     */
    public function sanitizeRichText(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '') {
            return '';
        }

        // Si el texto no tiene etiquetas HTML, convertir saltos de línea en párrafos.
        if (! str_contains($html, '<')) {
            $paragraphs = preg_split('/\R{2,}/', $html) ?: [$html];

            return implode('', array_map(
                fn (string $p) => '<p>'.nl2br(e(trim($p)), false).'</p>',
                array_filter($paragraphs, fn (string $p) => trim($p) !== '')
            ));
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML(
            '<?xml encoding="utf-8" ?><div id="__root">'.$html.'</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $dom->getElementById('__root');
        if (! $root) {
            return '<p>'.e(strip_tags($html)).'</p>';
        }

        $this->cleanNode($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $dom->saveHTML($child);
        }

        return trim($out);
    }

    private function cleanNode(DOMNode $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                // Eliminar por completo contenido peligroso
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'form', 'svg', 'math'], true)) {
                    $parent->removeChild($child);
                    continue;
                }

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    // Desenvolver etiqueta no permitida conservando texto/hijos seguros
                    $this->cleanNode($child);
                    while ($child->firstChild) {
                        $parent->insertBefore($child->firstChild, $child);
                    }
                    $parent->removeChild($child);
                    continue;
                }

                // Limpiar atributos
                $attrsToRemove = [];
                foreach ($child->attributes as $attr) {
                    $name = strtolower($attr->name);
                    if ($tag === 'a' && $name === 'href') {
                        $href = trim($attr->value);
                        $safe = $this->isSafeHttpUrl($href) || str_starts_with(strtolower($href), 'mailto:');
                        if (! $safe) {
                            $attrsToRemove[] = $attr->name;
                        }
                    } else {
                        $attrsToRemove[] = $attr->name;
                    }
                }
                foreach ($attrsToRemove as $name) {
                    $child->removeAttribute($name);
                }

                if ($tag === 'a' && $child->hasAttribute('href')) {
                    $child->setAttribute('target', '_blank');
                    $child->setAttribute('rel', 'noopener noreferrer');
                }

                $this->cleanNode($child);
            }
        }
    }

    public function generateIcs(CommunityEvent $event): string
    {
        $startUtc = $event->starts_at?->copy()->utc()->format('Ymd\THis\Z') ?? now()->utc()->format('Ymd\THis\Z');
        $endUtc = ($event->ends_at ?? $event->starts_at?->copy()->addHours(2) ?? now()->addHours(2))
            ->copy()
            ->utc()
            ->format('Ymd\THis\Z');
        $stampUtc = now()->utc()->format('Ymd\THis\Z');

        $locationParts = array_filter([
            $event->venue_name,
            $event->address,
            $event->city,
            $event->event_type !== CommunityEvent::TYPE_PRESENCIAL ? $event->online_url : null,
        ]);
        $location = implode(', ', $locationParts);
        $url = route('community.events.show', $event->slug);
        $description = trim(strip_tags((string) ($event->summary ?: $event->description)));
        if ($description !== '') {
            $description .= "\n\n";
        }
        $description .= "Más información: {$url}";

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Famedic//Comunidad//ES',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:community-event-'.$event->id.'@famedic.com.mx',
            'DTSTAMP:'.$stampUtc,
            'DTSTART:'.$startUtc,
            'DTEND:'.$endUtc,
            'SUMMARY:'.$this->escapeIcsText($event->title),
            'DESCRIPTION:'.$this->escapeIcsText($description),
            'LOCATION:'.$this->escapeIcsText($location),
            'URL:'.$url,
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", $lines)."\r\n";
    }

    public function googleCalendarUrl(CommunityEvent $event): string
    {
        $startUtc = $event->starts_at?->copy()->utc()->format('Ymd\THis\Z') ?? '';
        $endUtc = ($event->ends_at ?? $event->starts_at?->copy()->addHours(2))?->copy()->utc()->format('Ymd\THis\Z') ?? '';
        $location = implode(', ', array_filter([$event->venue_name, $event->address, $event->city]));
        $details = trim(strip_tags((string) ($event->summary ?: '')))
            ."\n\n"
            .route('community.events.show', $event->slug);

        return 'https://calendar.google.com/calendar/render?'.http_build_query([
            'action' => 'TEMPLATE',
            'text' => $event->title,
            'dates' => "{$startUtc}/{$endUtc}",
            'details' => trim($details),
            'location' => $location,
            'ctz' => $event->timezone ?: config('community.timezone', 'America/Mexico_City'),
        ]);
    }

    private function escapeIcsText(string $text): string
    {
        $text = str_replace(['\\', ';', ',', "\r\n", "\n", "\r"], ['\\\\', '\;', '\,', '\n', '\n', '\n'], $text);

        return $text;
    }

    /**
     * @return array{0:string,1:string,2:array<string,mixed>}|null
     */
    private function parseHttpUrl(string $url): ?array
    {
        if ($url === '' || strlen($url) > 2048 || preg_match('/[\s\x00-\x1F\x7F\\\\]/', $url)) {
            return null;
        }

        $parts = parse_url($url);

        if (! $parts || ! isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);

        return [strtolower($parts['host']), $parts['path'] ?? '/', $query];
    }
}
