<?php

namespace Database\Seeders;

use App\Models\CommunityCategory;
use App\Models\CommunityEvent;
use App\Models\CommunityEventMedia;
use App\Models\CommunitySocialPost;
use App\Services\Community\CommunitySettingsService;
use App\Services\Community\HomeCommunitySectionService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Seeder idempotente para el módulo de Comunidad.
 *
 * Uso en Forge / producción (sin db:seed):
 *   php artisan tinker --execute="app(\Database\Seeders\CommunitySeeder::class)->run();"
 */
class CommunitySeeder extends Seeder
{
    public function run(): void
    {
        $tz = config('community.timezone', 'America/Mexico_City');

        // 1. Ajustes generales (sólo si no existen aún)
        $settingsService = app(CommunitySettingsService::class);
        $currentSettings = $settingsService->get();
        $settingsService->save($currentSettings);

        // 2. Categorías
        $categories = [];
        $categoryDefs = [
            ['slug' => 'bienestar', 'name' => 'Bienestar', 'color' => '#2A9BD8', 'sort_order' => 1],
            ['slug' => 'prevencion', 'name' => 'Prevención', 'color' => '#1F1B4D', 'sort_order' => 2],
            ['slug' => 'platicas-medicas', 'name' => 'Pláticas Médicas', 'color' => '#16A34A', 'sort_order' => 3],
            ['slug' => 'salud-familiar', 'name' => 'Salud Familiar', 'color' => '#7C3AED', 'sort_order' => 4],
        ];

        foreach ($categoryDefs as $def) {
            $categories[$def['slug']] = CommunityCategory::firstOrCreate(
                ['slug' => $def['slug']],
                [
                    'name' => $def['name'],
                    'color' => $def['color'],
                    'sort_order' => $def['sort_order'],
                    'is_active' => true,
                ]
            );
        }

        // 3. Eventos de muestra (2 próximos, 2 pasados) usando imágenes locales existentes
        $upcoming1Start = Carbon::now($tz)->addDays(14)->setTime(10, 0, 0);
        $upcoming2Start = Carbon::now($tz)->addDays(28)->setTime(18, 30, 0);
        $past1Start = Carbon::now($tz)->subDays(20)->setTime(9, 30, 0);
        $past2Start = Carbon::now($tz)->subDays(45)->setTime(11, 0, 0);

        $events = [
            [
                'slug' => 'mas-anos-mas-energia-platica-prevencion',
                'title' => 'Más años, más energía: claves de salud preventiva',
                'community_category_id' => $categories['platicas-medicas']->id,
                'summary' => 'Aprende con especialistas qué estudios de rutina ayudan a detectar a tiempo factores de riesgo y mantener tu energía cada día.',
                'description' => '<p>En esta sesión presencial de la Comunidad Famedic revisaremos de forma práctica cómo interpretar tus chequeos anuales, qué hábitos tienen mayor impacto en tu metabolismo y cómo planear la salud preventiva de tu familia.</p><h3>¿Qué incluye?</h3><ul><li>Plática interactiva con médica especialista en medicina preventiva.</li><li>Espacio abierto de preguntas y respuestas.</li><li>Descuento exclusivo en check-ups para asistentes.</li></ul>',
                'event_type' => CommunityEvent::TYPE_HIBRIDO,
                'starts_at' => $upcoming1Start->copy()->utc(),
                'ends_at' => $upcoming1Start->copy()->addHours(2)->utc(),
                'timezone' => $tz,
                'venue_name' => 'Casa Famedic Monterrey',
                'address' => 'Av. Constitución 1200, Zona Centro',
                'city' => 'Monterrey, N.L.',
                'map_url' => 'https://maps.google.com/?q=Monterrey+Nuevo+Leon',
                'online_url' => 'https://famedic.com.mx/comunidad',
                'registration_url' => '/register',
                'registration_label' => 'Reservar mi lugar',
                'capacity' => 60,
                'is_free' => true,
                'price_label' => 'Gratuito',
                'cover_image_url' => '/images/home-redesign/stack-7.webp',
                'status' => CommunityEvent::STATUS_PUBLISHED,
                'is_featured' => true,
                'published_at' => now()->subDay(),
                'gallery' => [
                    ['url' => '/images/home-redesign/stack-7.webp', 'caption' => 'Sesión de plática preventiva Famedic'],
                ],
            ],
            [
                'slug' => 'taller-en-linea-lectura-de-estudios-clinicos',
                'title' => 'Taller en línea: entiende tus estudios de laboratorio sin complicaciones',
                'community_category_id' => $categories['prevencion']->id,
                'summary' => 'Conoce qué significan los indicadores más comunes de tu biometría hemática, química sanguínea y perfil lipídico.',
                'description' => '<p>Un taller práctico 100% en línea para que llegues mejor informado a tu consulta médica. Explicaremos en lenguaje claro los valores de referencia más frecuentes y cuándo conviene repetir un estudio.</p><ul><li>Duración: 90 minutos en vivo.</li><li>Incluye guía descargable para tu próximo check-up.</li></ul>',
                'event_type' => CommunityEvent::TYPE_EN_LINEA,
                'starts_at' => $upcoming2Start->copy()->utc(),
                'ends_at' => $upcoming2Start->copy()->addMinutes(90)->utc(),
                'timezone' => $tz,
                'venue_name' => null,
                'address' => null,
                'city' => 'En línea',
                'map_url' => null,
                'online_url' => 'https://famedic.com.mx/comunidad',
                'registration_url' => '/register',
                'registration_label' => 'Registrarme gratis',
                'capacity' => 200,
                'is_free' => true,
                'price_label' => 'Gratuito',
                'cover_image_url' => '/images/home-redesign/stack-6.webp',
                'status' => CommunityEvent::STATUS_PUBLISHED,
                'is_featured' => false,
                'published_at' => now()->subDay(),
                'gallery' => [],
            ],
            [
                'slug' => 'manana-de-yoga-y-bienestar-famedic',
                'title' => 'Mañana de yoga y bienestar integral',
                'community_category_id' => $categories['bienestar']->id,
                'summary' => 'Compartimos una mañana de movimiento consciente, respiración y consejos de nutrición preventiva junto a nuestra comunidad.',
                'description' => '<p>Más de 40 integrantes de la Comunidad Famedic nos acompañaron en una sesión guiada de yoga y movilidad, seguida de una charla breve sobre descanso y chequeos preventivos.</p><p>Gracias a todos los que asistieron y compartieron su energía.</p>',
                'event_type' => CommunityEvent::TYPE_PRESENCIAL,
                'starts_at' => $past1Start->copy()->utc(),
                'ends_at' => $past1Start->copy()->addHours(2)->utc(),
                'timezone' => $tz,
                'venue_name' => 'Estudio Verde San Pedro',
                'address' => 'Calz. del Valle 400',
                'city' => 'San Pedro Garza García, N.L.',
                'map_url' => 'https://maps.google.com/?q=San+Pedro+Garza+Garcia',
                'online_url' => null,
                'registration_url' => null,
                'registration_label' => 'Registrarme',
                'capacity' => 45,
                'is_free' => true,
                'price_label' => 'Gratuito',
                'cover_image_url' => '/images/home-redesign/stack-5.webp',
                'status' => CommunityEvent::STATUS_PUBLISHED,
                'is_featured' => true,
                'published_at' => $past1Start->copy()->subDays(10)->utc(),
                'gallery' => [
                    ['url' => '/images/home-redesign/stack-5.webp', 'caption' => 'Sesión grupal de yoga y movilidad'],
                    ['url' => '/images/home-redesign/stack-7.webp', 'caption' => 'Charla de cierre sobre hábitos saludables'],
                    ['url' => '/images/home-redesign/stack-4.webp', 'caption' => 'Convivencia con la comunidad'],
                ],
            ],
            [
                'slug' => 'jornada-de-salud-familiar-y-prevencion',
                'title' => 'Jornada de salud familiar y prevención temprana',
                'community_category_id' => $categories['salud-familiar']->id,
                'summary' => 'Un encuentro dedicado a padres, hijos y adultos mayores con orientación médica y recomendaciones de check-ups por etapa de vida.',
                'description' => '<p>Durante esta jornada revisamos qué estudios convienen en cada etapa de la vida, resolvimos dudas sobre preparación para análisis clínicos y compartimos herramientas para llevar el historial de salud familiar en un solo lugar.</p>',
                'event_type' => CommunityEvent::TYPE_PRESENCIAL,
                'starts_at' => $past2Start->copy()->utc(),
                'ends_at' => $past2Start->copy()->addHours(3)->utc(),
                'timezone' => $tz,
                'venue_name' => 'Parque Fundidora — Pabellón Salud',
                'address' => 'Av. Fundidora y Adolfo Prieto',
                'city' => 'Monterrey, N.L.',
                'map_url' => 'https://maps.google.com/?q=Parque+Fundidora+Monterrey',
                'online_url' => null,
                'registration_url' => null,
                'registration_label' => 'Registrarme',
                'capacity' => 80,
                'is_free' => true,
                'price_label' => 'Gratuito',
                'cover_image_url' => '/images/home-redesign/stack-3.webp',
                'status' => CommunityEvent::STATUS_PUBLISHED,
                'is_featured' => false,
                'published_at' => $past2Start->copy()->subDays(12)->utc(),
                'gallery' => [
                    ['url' => '/images/home-redesign/stack-3.webp', 'caption' => 'Familias participantes en la jornada'],
                    ['url' => '/images/home-redesign/stack-2.webp', 'caption' => 'Módulo de orientación médica preventiva'],
                ],
            ],
        ];

        foreach ($events as $def) {
            $gallery = $def['gallery'] ?? [];
            unset($def['gallery']);

            $event = CommunityEvent::firstOrCreate(
                ['slug' => $def['slug']],
                $def
            );

            if ($event->media()->count() === 0 && $gallery !== []) {
                foreach ($gallery as $idx => $item) {
                    CommunityEventMedia::create([
                        'community_event_id' => $event->id,
                        'media_type' => 'image',
                        'source' => 'local',
                        'url' => $item['url'],
                        'thumbnail_url' => $item['url'],
                        'caption' => $item['caption'] ?? null,
                        'sort_order' => $idx + 1,
                    ]);
                }
            }
        }

        // 4. Enlaces de redes sociales oficiales de Famedic (mismos que el footer)
        $socialDefs = [
            [
                'platform' => 'instagram',
                'title' => 'Instagram @famedicmx',
                'url' => 'https://www.instagram.com/famedicmx/',
                'caption' => 'Consejos rápidos de prevención, historias de eventos y avisos de nuestra comunidad.',
                'thumbnail_url' => '/images/home-redesign/stack-5.webp',
                'sort_order' => 1,
            ],
            [
                'platform' => 'facebook',
                'title' => 'Facebook Famedic MX',
                'url' => 'https://www.facebook.com/famedicmx/',
                'caption' => 'Transmisiones en vivo, promociones de estudios clínicos y calendario de actividades.',
                'thumbnail_url' => '/images/home-redesign/stack-7.webp',
                'sort_order' => 2,
            ],
            [
                'platform' => 'linkedin',
                'title' => 'LinkedIn Famedic',
                'url' => 'https://www.linkedin.com/company/famedic/',
                'caption' => 'Alianzas de salud corporativa, novedades del equipo y cultura de prevención.',
                'thumbnail_url' => '/images/home-redesign/stack-6.webp',
                'sort_order' => 3,
            ],
        ];

        foreach ($socialDefs as $def) {
            CommunitySocialPost::firstOrCreate(
                ['url' => $def['url']],
                [
                    ...$def,
                    'embed_url' => null,
                    'is_published' => true,
                ]
            );
        }

        // Nota: community_videos se deja vacío intencionalmente hasta que el equipo
        // suba videos reales a Cloudinary o pegue enlaces oficiales de YouTube/Vimeo.

        HomeCommunitySectionService::bumpCacheVersion();
    }
}
