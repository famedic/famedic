<?php

namespace App\Services\Blog;

/**
 * Lista explícita de proveedores admitidos para embeds del blog.
 *
 * Reproductores (bloque "embed"):
 *  - YouTube: youtube.com/watch?v=ID, youtu.be/ID, /shorts/ID, /embed/ID, /live/ID,
 *    m.youtube.com y youtube-nocookie.com. Admite t= / start= (segundos o 1m30s).
 *  - Spotify: open.spotify.com/{track|episode|show|album|playlist|artist}/ID
 *    (con o sin /intl-xx/ y /embed/) y URIs spotify:{tipo}:{id}.
 *
 * Redes sociales (bloque "social"):
 *  - Instagram: instagram.com/{p|reel|reels|tv}/CODIGO
 *  - Facebook: /{pagina}/posts|videos/ID, /watch?v=ID, /reel/ID, permalink.php, story.php,
 *    photo(.php), /share/{p|v|r}/CODIGO y fb.watch/CODIGO (estos dos últimos sólo como tarjeta).
 *  - TikTok: tiktok.com/@usuario/video/ID; vm./vt.tiktok.com sólo como tarjeta.
 */
class BlogEmbedParser
{
    private const YOUTUBE_HOSTS = ['youtube.com', 'www.youtube.com', 'm.youtube.com', 'youtu.be', 'www.youtu.be', 'youtube-nocookie.com', 'www.youtube-nocookie.com'];

    private const SPOTIFY_TYPES = ['track', 'episode', 'show', 'album', 'playlist', 'artist'];

    public function parseMedia(?string $url): ?array
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        if (preg_match('/^spotify:('.implode('|', self::SPOTIFY_TYPES).'):([A-Za-z0-9]{22})$/', $url, $m)) {
            return $this->spotify($m[1], $m[2]);
        }

        $parts = $this->parseHttpUrl($url);
        if (! $parts) {
            return null;
        }

        [$host, $path, $query] = $parts;

        if (in_array($host, self::YOUTUBE_HOSTS, true)) {
            return $this->youtube($host, $path, $query);
        }

        if ($host === 'open.spotify.com') {
            $pattern = '#^(?:/intl-[a-z]{2}(?:-[a-z]{2})?)?(?:/embed)?/('.implode('|', self::SPOTIFY_TYPES).')/([A-Za-z0-9]{22})/?$#i';
            if (preg_match($pattern, $path, $m)) {
                return $this->spotify(strtolower($m[1]), $m[2]);
            }
        }

        return null;
    }

    public function parseSocial(?string $url): ?array
    {
        $parts = $this->parseHttpUrl(trim((string) $url));

        if (! $parts) {
            return null;
        }

        [$host, $path, $query] = $parts;
        $embedsEnabled = (bool) config('blog.social_embeds_enabled', true);

        if (in_array($host, ['instagram.com', 'www.instagram.com'], true)) {
            if (preg_match('#^/(?:[A-Za-z0-9_.]+/)?(p|reel|reels|tv)/([A-Za-z0-9_-]{5,40})/?$#', $path, $m)) {
                $type = $m[1] === 'reels' ? 'reel' : $m[1];
                $canonical = "https://www.instagram.com/{$type}/{$m[2]}/";

                return $this->social('instagram', 'Instagram', $canonical, $embedsEnabled ? $canonical.'embed/' : null);
            }

            return null;
        }

        if (in_array($host, ['tiktok.com', 'www.tiktok.com', 'm.tiktok.com'], true)) {
            if (preg_match('#^/@([A-Za-z0-9_.]{1,40})/video/(\d{5,25})/?$#', $path, $m)) {
                $canonical = "https://www.tiktok.com/@{$m[1]}/video/{$m[2]}";

                return $this->social('tiktok', 'TikTok', $canonical, $embedsEnabled ? "https://www.tiktok.com/embed/v2/{$m[2]}" : null);
            }

            return null;
        }

        if (in_array($host, ['vm.tiktok.com', 'vt.tiktok.com'], true)) {
            if (preg_match('#^/([A-Za-z0-9]{5,20})/?$#', $path, $m)) {
                return $this->social('tiktok', 'TikTok', "https://{$host}/{$m[1]}/", null);
            }

            return null;
        }

        if ($host === 'fb.watch') {
            if (preg_match('#^/([A-Za-z0-9_-]{4,30})/?$#', $path, $m)) {
                return $this->social('facebook', 'Facebook', "https://fb.watch/{$m[1]}/", null);
            }

            return null;
        }

        if (in_array($host, ['facebook.com', 'www.facebook.com', 'm.facebook.com', 'web.facebook.com'], true)) {
            return $this->facebook($path, $query, $embedsEnabled);
        }

        return null;
    }

    private function facebook(string $path, array $query, bool $embedsEnabled): ?array
    {
        $base = 'https://www.facebook.com';
        $canonical = null;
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
        } elseif (in_array($path, ['/permalink.php', '/story.php'], true)
            && isset($query['story_fbid'], $query['id'])
            && preg_match('/^[A-Za-z0-9]{1,60}$/', (string) $query['story_fbid'])
            && preg_match('/^\d{1,25}$/', (string) $query['id'])) {
            $canonical = "{$base}{$path}?story_fbid={$query['story_fbid']}&id={$query['id']}";
            $plugin = 'post';
        } elseif (in_array($path, ['/photo', '/photo/', '/photo.php'], true) && isset($query['fbid']) && preg_match('/^\d{1,25}$/', (string) $query['fbid'])) {
            $canonical = "{$base}/photo/?fbid={$query['fbid']}";
            $plugin = 'post';
        } elseif (preg_match('#^/share/([pvr])/([A-Za-z0-9_-]{4,40})/?$#', $path, $m)) {
            $canonical = "{$base}/share/{$m[1]}/{$m[2]}/";
        }

        if (! $canonical) {
            return null;
        }

        $embedUrl = ($embedsEnabled && $plugin)
            ? "{$base}/plugins/{$plugin}.php?href=".rawurlencode($canonical).'&show_text=true&width=500'
            : null;

        return $this->social('facebook', 'Facebook', $canonical, $embedUrl);
    }

    private function youtube(string $host, string $path, array $query): ?array
    {
        $id = null;

        if (str_contains($host, 'youtu.be')) {
            if (preg_match('#^/([A-Za-z0-9_-]{11})/?$#', $path, $m)) {
                $id = $m[1];
            }
        } elseif (preg_match('#^/(?:shorts|embed|live|v)/([A-Za-z0-9_-]{11})/?$#', $path, $m)) {
            $id = $m[1];
        } elseif (preg_match('#^/watch/?$#', $path) && isset($query['v']) && preg_match('/^[A-Za-z0-9_-]{11}$/', (string) $query['v'])) {
            $id = $query['v'];
        }

        if (! $id) {
            return null;
        }

        $start = $this->parseStart($query['t'] ?? $query['start'] ?? null);
        $embed = "https://www.youtube-nocookie.com/embed/{$id}?rel=0".($start ? "&start={$start}" : '');

        return [
            'provider' => 'youtube',
            'provider_label' => 'YouTube',
            'kind' => 'video',
            'id' => $id,
            'start' => $start,
            'url' => "https://www.youtube.com/watch?v={$id}".($start ? "&t={$start}s" : ''),
            'embed_url' => $embed,
            'thumbnail_url' => "https://i.ytimg.com/vi/{$id}/hqdefault.jpg",
            'height' => null,
        ];
    }

    private function spotify(string $type, string $id): array
    {
        return [
            'provider' => 'spotify',
            'provider_label' => 'Spotify',
            'kind' => $type,
            'id' => $id,
            'start' => null,
            'url' => "https://open.spotify.com/{$type}/{$id}",
            'embed_url' => "https://open.spotify.com/embed/{$type}/{$id}",
            'thumbnail_url' => null,
            'height' => in_array($type, ['track', 'episode'], true) ? 152 : 352,
        ];
    }

    private function social(string $provider, string $label, string $url, ?string $embedUrl): array
    {
        return [
            'provider' => $provider,
            'provider_label' => $label,
            'url' => $url,
            'embed_url' => $embedUrl,
        ];
    }

    private function parseStart(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $value = (string) $value;

        if (preg_match('/^\d{1,6}s?$/', $value)) {
            $seconds = (int) $value;
        } elseif (preg_match('/^(?:(\d{1,2})h)?(?:(\d{1,3})m)?(?:(\d{1,5})s)?$/', $value, $m) && $value !== '') {
            $seconds = ((int) ($m[1] ?? 0)) * 3600 + ((int) ($m[2] ?? 0)) * 60 + ((int) ($m[3] ?? 0));
        } else {
            return null;
        }

        return $seconds > 0 ? $seconds : null;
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

        if (! in_array(strtolower($parts['scheme']), ['http', 'https'], true) || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return null;
        }

        parse_str($parts['query'] ?? '', $query);

        return [strtolower($parts['host']), $parts['path'] ?? '/', $query];
    }
}
