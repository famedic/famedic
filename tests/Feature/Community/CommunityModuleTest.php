<?php

use App\Models\Administrator;
use App\Models\CommunityCategory;
use App\Models\CommunityEvent;
use App\Models\CommunitySocialPost;
use App\Models\CommunityVideo;
use App\Models\User;
use App\Services\Community\CommunityCloudinaryService;
use App\Services\Community\CommunityEmbedService;
use App\Services\Community\HomeCommunitySectionService;
use Database\Seeders\CommunitySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function makeCommunityAdmin(): User
{
    $user = User::factory()->create();
    Administrator::factory()->create(['user_id' => $user->id]);

    return $user->fresh('administrator');
}

it('renders public community pages and hides draft events', function () {
    $upcoming = CommunityEvent::create([
        'title' => 'Plática Próxima de Prevención',
        'slug' => 'platica-proxima-prevencion',
        'summary' => 'Resumen de prueba',
        'description' => '<p>Contenido seguro</p>',
        'event_type' => CommunityEvent::TYPE_PRESENCIAL,
        'starts_at' => now()->addDays(5),
        'ends_at' => now()->addDays(5)->addHours(2),
        'timezone' => 'America/Mexico_City',
        'city' => 'Monterrey',
        'status' => CommunityEvent::STATUS_PUBLISHED,
        'published_at' => now()->subHour(),
    ]);

    $past = CommunityEvent::create([
        'title' => 'Evento Pasado de Bienestar',
        'slug' => 'evento-pasado-bienestar',
        'event_type' => CommunityEvent::TYPE_EN_LINEA,
        'starts_at' => now()->subDays(10),
        'ends_at' => now()->subDays(10)->addHours(1),
        'timezone' => 'America/Mexico_City',
        'status' => CommunityEvent::STATUS_PUBLISHED,
        'published_at' => now()->subDays(15),
    ]);

    $draft = CommunityEvent::create([
        'title' => 'Borrador Interno',
        'slug' => 'borrador-interno',
        'event_type' => CommunityEvent::TYPE_PRESENCIAL,
        'starts_at' => now()->addDays(7),
        'timezone' => 'America/Mexico_City',
        'status' => CommunityEvent::STATUS_DRAFT,
    ]);

    $this->get('/comunidad')->assertOk();
    $this->get('/comunidad/eventos?tab=proximos')->assertOk();
    $this->get('/comunidad/eventos?tab=pasados')->assertOk();
    $this->get('/comunidad/videos')->assertOk();
    $this->get('/comunidad/eventos/'.$upcoming->slug)->assertOk();
    $this->get('/comunidad/eventos/'.$past->slug)->assertOk();

    // Descarga de calendario .ics
    $ics = $this->get('/comunidad/eventos/'.$upcoming->slug.'/calendario.ics');
    $ics->assertOk();
    expect($ics->headers->get('content-type'))->toContain('text/calendar');
    expect($ics->getContent())->toContain('BEGIN:VCALENDAR', 'Plática Próxima de Prevención');

    // Borradores no visibles públicamente
    $this->get('/comunidad/eventos/'.$draft->slug)->assertNotFound();
    $this->get('/comunidad/eventos/'.$draft->slug.'/calendario.ics')->assertNotFound();
});

it('derives upcoming and past scopes strictly from event dates', function () {
    $upcoming = CommunityEvent::create([
        'title' => 'Futuro',
        'slug' => 'futuro',
        'event_type' => 'presencial',
        'starts_at' => now()->addDays(2),
        'ends_at' => now()->addDays(2)->addHour(),
        'status' => 'published',
    ]);

    $ongoing = CommunityEvent::create([
        'title' => 'En curso',
        'slug' => 'en-curso',
        'event_type' => 'en_linea',
        'starts_at' => now()->subMinutes(30),
        'ends_at' => now()->addMinutes(30),
        'status' => 'published',
    ]);

    $past = CommunityEvent::create([
        'title' => 'Pasado',
        'slug' => 'pasado',
        'event_type' => 'presencial',
        'starts_at' => now()->subDays(3),
        'ends_at' => now()->subDays(3)->addHours(2),
        'status' => 'published',
    ]);

    $upcomingIds = CommunityEvent::query()->upcoming()->pluck('id')->all();
    $pastIds = CommunityEvent::query()->past()->pluck('id')->all();

    expect($upcomingIds)->toContain($upcoming->id, $ongoing->id)
        ->not->toContain($past->id);
    expect($pastIds)->toContain($past->id)
        ->not->toContain($upcoming->id, $ongoing->id);
});

it('enforces admin authorization on community admin routes', function () {
    // Invitado
    $this->get('/admin/comunidad')->assertRedirect('/login');
    $this->post('/admin/comunidad/eventos', ['title' => 'Test'])->assertRedirect('/login');

    // Usuario sin cuenta de administrador
    $regular = User::factory()->create();
    $this->actingAs($regular)->get('/admin/comunidad')->assertNotFound();

    // Administrador autenticado
    $admin = makeCommunityAdmin();
    $this->actingAs($admin)->get('/admin/comunidad')->assertOk();
});

it('validates URLs, parses YouTube/Vimeo/social embeds and sanitizes rich text', function () {
    $svc = app(CommunityEmbedService::class);

    // YouTube -> youtube-nocookie
    $yt = $svc->parseVideoUrl('https://youtu.be/dQw4w9WgXcQ');
    expect($yt)->not->toBeNull()
        ->and($yt['source'])->toBe('youtube')
        ->and($yt['embed_url'])->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0')
        ->and($yt['thumbnail_url'])->toBe('https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg');

    // Vimeo -> dnt=1
    $vm = $svc->parseVideoUrl('https://vimeo.com/123456789');
    expect($vm)->not->toBeNull()
        ->and($vm['source'])->toBe('vimeo')
        ->and($vm['embed_url'])->toBe('https://player.vimeo.com/video/123456789?dnt=1');

    // Esquemas peligrosos rechazados
    expect($svc->isSafeHttpUrl('javascript:alert(1)'))->toBeFalse();
    expect($svc->isSafeHttpUrl('data:text/html,<script>alert(1)</script>'))->toBeFalse();
    expect($svc->parseVideoUrl('https://evil.example.com/watch?v=dQw4w9WgXcQ'))->toBeNull();

    // Auto-detección de redes sociales
    $ig = $svc->parseSocialUrl('https://www.instagram.com/reel/CxYz12345/');
    expect($ig['platform'])->toBe('instagram')
        ->and($ig['embed_url'])->toBe('https://www.instagram.com/reel/CxYz12345/embed/');

    $li = $svc->parseSocialUrl('https://www.linkedin.com/company/famedic/');
    expect($li['platform'])->toBe('linkedin')
        ->and($li['embed_url'])->toBeNull();

    // Sanitización HTML
    $dirty = '<p onclick="alert(1)">Hola <strong>mundo</strong></p><script>evil()</script><iframe src="https://evil.com"></iframe><a href="javascript:alert(1)">mal</a><a href="https://famedic.com.mx">bien</a>';
    $clean = $svc->sanitizeRichText($dirty);
    expect($clean)->not->toContain('<script', '<iframe', 'onclick', 'javascript:');
    expect($clean)->toContain('<p>Hola <strong>mundo</strong></p>', 'href="https://famedic.com.mx"', 'rel="noopener noreferrer"');
});

it('signs and verifies Cloudinary uploads without leaking secrets and degrades when unconfigured', function () {
    config([
        'community.cloudinary.cloud_name' => 'demo-cloud',
        'community.cloudinary.api_key' => 'test-key',
        'community.cloudinary.api_secret' => 'super-secret-value',
        'community.cloudinary.folder' => 'famedic/community',
    ]);

    $svc = app(CommunityCloudinaryService::class);
    expect($svc->isConfigured())->toBeTrue();

    $ticket = $svc->createUploadTicket('video', 'charla.mp4', 1024 * 1024, 'video/mp4');
    expect(json_encode($ticket))->not->toContain('super-secret-value')
        ->and($ticket['upload_url'])->toBe('https://api.cloudinary.com/v1_1/demo-cloud/video/upload')
        ->and($ticket['public_id'])->toStartWith('famedic/community/videos/');

    $version = 1735000000;
    $sig = sha1("public_id={$ticket['public_id']}&version={$version}super-secret-value");
    $asset = $svc->verifyUploadedAsset(
        'video',
        $ticket['public_id'],
        $version,
        $sig,
        "https://res.cloudinary.com/demo-cloud/video/upload/v{$version}/{$ticket['public_id']}.mp4",
        95.4
    );

    expect($asset['source'])->toBe('cloudinary')
        ->and($asset['duration_seconds'])->toBe(95)
        ->and($asset['thumbnail_url'])->toContain('.jpg');

    // Sin configurar: degrada sin romper
    config(['community.cloudinary.api_secret' => '']);
    expect($svc->isConfigured())->toBeFalse();
    expect($svc->limitsForFrontend()['cloudinary_configured'])->toBeFalse();
});

it('allows admin to create events, videos and social posts', function () {
    $admin = makeCommunityAdmin();

    $this->actingAs($admin)
        ->post('/admin/comunidad/eventos', [
            'title' => 'Jornada de Salud Test',
            'event_type' => 'presencial',
            'starts_at' => now()->addDays(10)->format('Y-m-d\TH:i'),
            'city' => 'Monterrey',
            'description' => '<p>Texto</p><script>alert(1)</script>',
            'status' => 'published',
            'is_free' => true,
        ])
        ->assertRedirect();

    $event = CommunityEvent::query()->where('title', 'Jornada de Salud Test')->first();
    expect($event)->not->toBeNull()
        ->and($event->description)->not->toContain('<script');

    $this->actingAs($admin)
        ->post('/admin/comunidad/videos', [
            'title' => 'Video de prueba YouTube',
            'source' => 'youtube',
            'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'is_published' => true,
        ])
        ->assertRedirect();

    expect(CommunityVideo::query()->where('title', 'Video de prueba YouTube')->first()?->embed_url)
        ->toBe('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?rel=0');

    $this->actingAs($admin)
        ->post('/admin/comunidad/redes', [
            'url' => 'https://www.instagram.com/famedicmx/',
            'title' => 'Perfil oficial',
            'is_published' => true,
        ])
        ->assertRedirect();

    expect(CommunitySocialPost::query()->where('title', 'Perfil oficial')->first()?->platform)
        ->toBe('instagram');
});

it('resolves next upcoming event for home section and respects manual mode', function () {
    CommunityEvent::create([
        'title' => 'Evento Pasado',
        'slug' => 'evento-pasado-home',
        'event_type' => 'presencial',
        'starts_at' => now()->subDays(5),
        'status' => 'published',
    ]);

    $next = CommunityEvent::create([
        'title' => 'Siguiente Evento Real',
        'slug' => 'siguiente-evento-real',
        'event_type' => 'presencial',
        'starts_at' => now()->addDays(3),
        'cover_image_url' => '/images/home-redesign/stack-7.webp',
        'status' => 'published',
    ]);

    HomeCommunitySectionService::bumpCacheVersion();
    $svc = app(HomeCommunitySectionService::class);

    $auto = $svc->resolve(['events_source' => 'auto']);
    expect($auto)->not->toBeNull()
        ->and($auto['title'])->toBe($next->title)
        ->and($auto['url'])->toEndWith('/comunidad/eventos/siguiente-evento-real');

    $manual = $svc->resolve(['events_source' => 'manual']);
    expect($manual)->toBeNull();
});

it('runs CommunitySeeder idempotently without duplicating records', function () {
    app(CommunitySeeder::class)->run();
    $firstEvents = CommunityEvent::query()->count();
    $firstSocial = CommunitySocialPost::query()->count();
    $firstCats = CommunityCategory::query()->count();

    app(CommunitySeeder::class)->run();

    expect(CommunityEvent::query()->count())->toBe($firstEvents)
        ->and(CommunitySocialPost::query()->count())->toBe($firstSocial)
        ->and(CommunityCategory::query()->count())->toBe($firstCats)
        ->and($firstEvents)->toBe(4)
        ->and(CommunityEvent::query()->published()->upcoming()->count())->toBe(2)
        ->and(CommunityEvent::query()->published()->past()->count())->toBe(2);
});
