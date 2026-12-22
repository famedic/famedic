<?php

use App\Models\BlogArticle;
use App\Models\BlogArticleEvent;
use App\Models\BlogArticleReaction;
use App\Models\BlogCategory;
use App\Models\BlogComment;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Services\Blog\BlogCommunityService;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

it('registra vistas con cookie visitante, deduplica en 30 minutos y soporta usuarios logueados', function () {
    $article = blogPublishedArticle();

    // 1. Primera vista de visitante anónimo: guarda evento y emite cookie famedic_blog_visitor.
    $first = $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'session_key' => 'sess-visitor-1',
    ]);

    $first->assertOk()
        ->assertJson(['ok' => true])
        ->assertCookie(BlogCommunityService::VISITOR_COOKIE);

    expect(BlogArticleEvent::query()->where('blog_article_id', $article->id)->count())->toBe(1);

    $visitorToken = BlogArticleEvent::query()->where('blog_article_id', $article->id)->value('visitor_token');
    expect($visitorToken)->not->toBeEmpty();

    // 2. Repetición del mismo visitante dentro de 30 min -> deduplicada (no crea otra fila).
    $this->withCredentials()->withCookie(BlogCommunityService::VISITOR_COOKIE, $visitorToken)
        ->postJson(route('blog.articles.events.store', $article->slug), [
            'event_type' => BlogArticleEvent::EVENT_VIEW,
            'session_key' => 'sess-visitor-2',
        ])
        ->assertOk();

    expect(BlogArticleEvent::query()->where('blog_article_id', $article->id)->count())->toBe(1);

    // 3. Después de 31 minutos el mismo visitante sí vuelve a contar como nueva vista.
    BlogArticleEvent::query()->where('blog_article_id', $article->id)->update([
        'occurred_at' => now()->subMinutes(31),
    ]);

    $this->withCredentials()->withCookie(BlogCommunityService::VISITOR_COOKIE, $visitorToken)
        ->postJson(route('blog.articles.events.store', $article->slug), [
            'event_type' => BlogArticleEvent::EVENT_VIEW,
            'session_key' => 'sess-visitor-3',
        ])
        ->assertOk();

    expect(BlogArticleEvent::query()->where('blog_article_id', $article->id)->count())->toBe(2);

    // 4. Usuario autenticado registra vista por user_id y se deduplica en 30 min.
    $user = User::factory()->create();

    $this->actingAs($user)
        ->postJson(route('blog.articles.events.store', $article->slug), [
            'event_type' => BlogArticleEvent::EVENT_VIEW,
            'session_key' => 'sess-user-1',
        ])
        ->assertOk();

    $this->actingAs($user)
        ->postJson(route('blog.articles.events.store', $article->slug), [
            'event_type' => BlogArticleEvent::EVENT_VIEW,
            'session_key' => 'sess-user-2',
        ])
        ->assertOk();

    expect(
        BlogArticleEvent::query()
            ->where('blog_article_id', $article->id)
            ->where('user_id', $user->id)
            ->where('event_type', BlogArticleEvent::EVENT_VIEW)
            ->count()
    )->toBe(1);
});

it('clasifica fuentes de tráfico automáticamente según utm y referrer e ignora bots', function () {
    $article = blogPublishedArticle();
    $appHost = parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost';

    // Newsletter por UTM
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'utm_medium' => 'newsletter',
    ])->assertOk();

    // Búsqueda interna
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'referrer' => "https://{$appHost}/educacion-en-salud/articulos?q=glucosa",
    ])->assertOk();

    // Navegación interna del blog
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'referrer' => "https://{$appHost}/educacion-en-salud/otro-articulo",
    ])->assertOk();

    // Buscador externo (Google)
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'referrer' => 'https://www.google.com/search?q=quimica+sanguinea',
    ])->assertOk();

    // Redes sociales (Facebook)
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'referrer' => 'https://l.facebook.com/l.php?u=test',
    ])->assertOk();

    // Referencia externa
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'referrer' => 'https://portal-medico.example.org/guia',
    ])->assertOk();

    // Bot: debe ignorarse silenciosamente
    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')
        ->postJson(route('blog.articles.events.store', $article->slug), [
            'event_type' => BlogArticleEvent::EVENT_VIEW,
        ])->assertOk();

    $sources = BlogArticleEvent::query()
        ->where('blog_article_id', $article->id)
        ->orderBy('id')
        ->pluck('source')
        ->all();

    expect($sources)->toBe([
        BlogArticleEvent::SOURCE_NEWSLETTER,
        BlogArticleEvent::SOURCE_INTERNAL_SEARCH,
        BlogArticleEvent::SOURCE_INTERNAL_BLOG,
        BlogArticleEvent::SOURCE_SEARCH_ENGINE,
        BlogArticleEvent::SOURCE_SOCIAL,
        BlogArticleEvent::SOURCE_REFERRAL,
    ]);
});

it('registra read_progress, read_complete deduplicado por sesión y cta_click', function () {
    $article = blogPublishedArticle();

    // read_progress inicial
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_READ_PROGRESS,
        'session_key' => 'read-sess-1',
        'scroll_depth' => 45,
        'read_seconds' => 25,
    ])->assertOk();

    // read_progress actualizado en la misma sesión -> actualiza máximo sin crear duplicado
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_READ_PROGRESS,
        'session_key' => 'read-sess-1',
        'scroll_depth' => 80,
        'read_seconds' => 70,
    ])->assertOk();

    expect(
        BlogArticleEvent::query()
            ->where('blog_article_id', $article->id)
            ->where('event_type', BlogArticleEvent::EVENT_READ_PROGRESS)
            ->count()
    )->toBe(1);

    $progress = BlogArticleEvent::query()
        ->where('blog_article_id', $article->id)
        ->where('event_type', BlogArticleEvent::EVENT_READ_PROGRESS)
        ->first();

    expect($progress->scroll_depth)->toBe(80)
        ->and($progress->read_seconds)->toBe(70);

    // read_complete duplicado en la misma sesión -> conserva 1 fila con valores máximos
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_READ_COMPLETE,
        'session_key' => 'read-sess-1',
        'scroll_depth' => 85,
        'read_seconds' => 90,
    ])->assertOk();

    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_READ_COMPLETE,
        'session_key' => 'read-sess-1',
        'scroll_depth' => 100,
        'read_seconds' => 120,
    ])->assertOk();

    expect(
        BlogArticleEvent::query()
            ->where('blog_article_id', $article->id)
            ->where('event_type', BlogArticleEvent::EVENT_READ_COMPLETE)
            ->count()
    )->toBe(1);

    // cta_click
    $this->postJson(route('blog.articles.events.store', $article->slug), [
        'event_type' => BlogArticleEvent::EVENT_CTA_CLICK,
        'session_key' => 'read-sess-1',
        'cta_label' => 'Agendar estudio',
        'cta_destination' => '/laboratorios/quimica-sanguinea',
        'cta_position' => 'block_cta',
    ])->assertOk();

    $cta = BlogArticleEvent::query()
        ->where('blog_article_id', $article->id)
        ->where('event_type', BlogArticleEvent::EVENT_CTA_CLICK)
        ->first();

    expect($cta)->not->toBeNull()
        ->and($cta->cta_label)->toBe('Agendar estudio')
        ->and($cta->cta_destination)->toBe('/laboratorios/quimica-sanguinea')
        ->and($cta->cta_position)->toBe('block_cta');
});

it('devuelve 404 al registrar eventos en artículos borrador o inexistentes', function () {
    $draft = BlogArticle::factory()->create(['slug' => 'articulo-borrador-analitica']);

    $this->postJson(route('blog.articles.events.store', $draft->slug), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
    ])->assertNotFound();

    $this->postJson(route('blog.articles.events.store', 'articulo-inexistente-xyz'), [
        'event_type' => BlogArticleEvent::EVENT_VIEW,
    ])->assertNotFound();
});

it('restringe el panel de analítica y exportación CSV a administradores con permiso manageAll', function () {
    // Escritor sin blog.manage.all -> 403
    blogWriter();
    $this->get(route('admin.blog.analytics.index'))->assertForbidden();
    $this->get(route('admin.blog.analytics.export'))->assertForbidden();

    // Admin con permisos -> 200
    blogAdmin();
    $this->get(route('admin.blog.analytics.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Admin/Blog/Analytics/Index'));
});

it('calcula métricas agregadas, filtros por rango y categoría y exporta CSV correctamente', function () {
    blogAdmin();

    $catLab = BlogCategory::factory()->create(['name' => 'Laboratorio']);
    $catNutri = BlogCategory::factory()->create(['name' => 'Nutrición']);

    $artLab = blogPublishedArticle(['title' => 'Guía de química sanguínea'], null, $catLab);
    $artNutri = blogPublishedArticle(['title' => 'Hidratación diaria'], null, $catNutri);

    $reader = User::factory()->create();

    // Eventos recientes en artLab (dentro de 7d): 2 vistas (2 únicos), 1 read_complete (100s), 1 cta_click
    BlogArticleEvent::create([
        'blog_article_id' => $artLab->id,
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'user_id' => $reader->id,
        'source' => BlogArticleEvent::SOURCE_SEARCH_ENGINE,
        'device_type' => BlogArticleEvent::DEVICE_MOBILE,
        'occurred_at' => now()->subDays(2),
    ]);
    BlogArticleEvent::create([
        'blog_article_id' => $artLab->id,
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'visitor_token' => 'visitor-token-abc1234567890',
        'source' => BlogArticleEvent::SOURCE_SOCIAL,
        'device_type' => BlogArticleEvent::DEVICE_DESKTOP,
        'occurred_at' => now()->subDay(),
    ]);
    BlogArticleEvent::create([
        'blog_article_id' => $artLab->id,
        'event_type' => BlogArticleEvent::EVENT_READ_COMPLETE,
        'visitor_token' => 'visitor-token-abc1234567890',
        'scroll_depth' => 92,
        'read_seconds' => 100,
        'occurred_at' => now()->subDay(),
    ]);
    BlogArticleEvent::create([
        'blog_article_id' => $artLab->id,
        'event_type' => BlogArticleEvent::EVENT_CTA_CLICK,
        'visitor_token' => 'visitor-token-abc1234567890',
        'cta_label' => 'Agendar química sanguínea',
        'cta_destination' => '/laboratorios',
        'cta_position' => 'block_cta',
        'occurred_at' => now()->subDay(),
    ]);

    // Evento antiguo en artNutri (hace 45 días: fuera de 30d, dentro de 90d)
    BlogArticleEvent::create([
        'blog_article_id' => $artNutri->id,
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'visitor_token' => 'visitor-token-old1234567890',
        'source' => BlogArticleEvent::SOURCE_DIRECT,
        'device_type' => BlogArticleEvent::DEVICE_DESKTOP,
        'occurred_at' => now()->subDays(45),
    ]);

    // Engagement asociado a artLab
    BlogArticleReaction::create([
        'blog_article_id' => $artLab->id,
        'reaction_type' => BlogArticleReaction::TYPE_USEFUL,
        'user_id' => $reader->id,
    ]);
    BlogComment::create([
        'blog_article_id' => $artLab->id,
        'user_id' => $reader->id,
        'author_name' => 'Paciente Prueba',
        'body' => 'Muy clara la guía de ayuno.',
        'status' => BlogComment::STATUS_APPROVED,
    ]);
    NewsletterSubscriber::create([
        'email' => 'lector.analitica@example.com',
        'name' => 'Lector Analítica',
        'status' => NewsletterSubscriber::STATUS_ACTIVE,
        'source' => 'health_education_article',
        'blog_article_id' => $artLab->id,
        'subscribed_at' => now()->subDay(),
    ]);

    // 1. Consulta rango 30d (solo artLab debe entrar)
    $this->get(route('admin.blog.analytics.index', ['range' => '30d']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Blog/Analytics/Index')
            ->where('filters.range', '30d')
            ->where('kpis.views', 2)
            ->where('kpis.unique_readers', 2)
            ->where('kpis.read_completes', 1)
            ->where('kpis.completion_rate', 50)
            ->where('kpis.avg_read_seconds', 100)
            ->where('kpis.cta_clicks', 1)
            ->where('kpis.ctr', 50)
            ->where('kpis.reactions_count', 1)
            ->where('kpis.comments_count', 1)
            ->where('kpis.newsletter_subscribers_count', 1)
            ->has('topArticles', 1)
            ->where('topArticles.0.title', 'Guía de química sanguínea')
            ->has('sources', 2)
            ->has('devices', 2)
            ->has('topCtas', 1)
            ->where('topCtas.0.cta_label', 'Agendar química sanguínea')
        );

    // 2. Consulta rango 90d con filtro por categoría Nutrición (solo artNutri)
    $this->get(route('admin.blog.analytics.index', ['range' => '90d', 'category_id' => $catNutri->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('kpis.views', 1)
            ->has('topArticles', 1)
            ->where('topArticles.0.title', 'Hidratación diaria')
        );

    // 3. Exportación CSV
    $export = $this->get(route('admin.blog.analytics.export', ['range' => '30d']));
    $export->assertOk();
    expect($export->headers->get('content-type'))->toContain('text/csv');

    $csv = $export->streamedContent();
    expect(str_starts_with($csv, "\xEF\xBB\xBF"))->toBeTrue()
        ->and($csv)->toContain('Artículo,Categoría,Vistas')
        ->and($csv)->toContain('Guía de química sanguínea')
        ->and($csv)->not->toContain('Hidratación diaria');
});
