<?php

namespace App\Services\Blog;

final class BlogInternalHosts
{
    /**
     * Hosts considerados "Famedic" para enlaces internos y CTA.
     *
     * @return list<string>
     */
    public static function all(): array
    {
        $hosts = ['famedic.com.mx', 'www.famedic.com.mx'];

        $appHost = parse_url((string) config('app.url'), PHP_URL_HOST);
        if ($appHost) {
            $hosts[] = strtolower($appHost);
        }

        return array_values(array_unique($hosts));
    }
}
