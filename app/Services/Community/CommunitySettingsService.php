<?php

namespace App\Services\Community;

use App\Models\CommunitySetting;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CommunitySettingsService
{
    public const KEY_GENERAL = 'general';

    public static function defaults(): array
    {
        return [
            'hero_badge' => 'Comunidad Famedic',
            'hero_title' => 'Aprende, participa y cuida tu salud en comunidad.',
            'hero_subtitle' => 'Eventos presenciales y en línea, pláticas con especialistas, videos educativos y nuestra conversación diaria en redes sociales.',
            'join_cta_label' => 'Unirme gratis',
            'join_cta_url' => '/register',
            'upcoming_heading' => 'Próximos eventos',
            'upcoming_subtitle' => 'Reserva tu lugar en nuestras próximas sesiones, talleres y jornadas de salud.',
            'past_heading' => 'Eventos pasados',
            'past_subtitle' => 'Revive los mejores momentos, galerías y aprendizajes de nuestra comunidad.',
            'videos_heading' => 'Videos y pláticas',
            'videos_subtitle' => 'Contenido práctico de salud y bienestar listo para ver cuando quieras.',
            'social_heading' => 'Síguenos en redes',
            'social_subtitle' => 'Consejos diarios, avisos de eventos y novedades de la comunidad Famedic.',
            'social_profiles' => [
                ['platform' => 'instagram', 'label' => 'Instagram', 'handle' => '@famedicmx', 'url' => 'https://www.instagram.com/famedicmx/'],
                ['platform' => 'facebook', 'label' => 'Facebook', 'handle' => 'Famedic MX', 'url' => 'https://www.facebook.com/famedicmx/'],
                ['platform' => 'linkedin', 'label' => 'LinkedIn', 'handle' => 'Famedic', 'url' => 'https://www.linkedin.com/company/famedic/'],
            ],
        ];
    }

    public function get(): array
    {
        $defaults = self::defaults();

        try {
            if (! Schema::hasTable('community_settings')) {
                return $defaults;
            }

            $row = CommunitySetting::query()->where('key', self::KEY_GENERAL)->first();
            if (! $row || ! is_array($row->value)) {
                return $defaults;
            }

            $merged = array_merge($defaults, $row->value);
            if (! isset($merged['social_profiles']) || ! is_array($merged['social_profiles'])) {
                $merged['social_profiles'] = $defaults['social_profiles'];
            }

            return $merged;
        } catch (Throwable $e) {
            report($e);

            return $defaults;
        }
    }

    public function save(array $payload): array
    {
        $defaults = self::defaults();
        $clean = [];

        foreach ($defaults as $key => $defaultValue) {
            if ($key === 'social_profiles') {
                continue;
            }
            $clean[$key] = trim((string) ($payload[$key] ?? $defaultValue));
        }

        $profiles = [];
        foreach (($payload['social_profiles'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }
            $url = trim((string) ($item['url'] ?? ''));
            $label = trim((string) ($item['label'] ?? ''));
            if ($url === '' || $label === '') {
                continue;
            }
            $profiles[] = [
                'platform' => (string) ($item['platform'] ?? 'other'),
                'label' => $label,
                'handle' => trim((string) ($item['handle'] ?? '')),
                'url' => $url,
            ];
        }
        $clean['social_profiles'] = $profiles;

        CommunitySetting::updateOrCreate(
            ['key' => self::KEY_GENERAL],
            ['value' => $clean]
        );

        return $clean;
    }
}
