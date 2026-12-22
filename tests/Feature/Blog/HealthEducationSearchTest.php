<?php

use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogSearchLog;
use Illuminate\Foundation\Testing\RefreshDatabase;

require_once __DIR__.'/helpers.php';

uses(RefreshDatabase::class);

it('returns popular queries and topics when suggestions query is empty', function () {
    $cat = BlogCategory::factory()->create(['name' => 'Laboratorio', 'slug' => 'laboratorio']);
    blogPublishedArticle(['title' => 'Guía de ayuno clínico'], null, $cat);

    $response = $this->getJson(route('blog.search.suggestions'))
        ->assertOk()
        ->assertJsonStructure([
            'query',
            'normalized_query',
            'synonym_terms',
            'topics' => [['name', 'slug', 'articles_count', 'url']],
            'articles',
            'popular_queries',
            'total_matches',
        ]);

    expect($response->json('query'))->toBe('');
    expect($response->json('articles'))->toBe([]);
    expect($response->json('popular_queries'))->not->toBeEmpty();
    expect($response->json('topics.0.slug'))->toBe('laboratorio');
});

it('searches title, excerpt, content blocks and respects relevance order and topic filter', function () {
    $lab = BlogCategory::factory()->create(['name' => 'Laboratorio', 'slug' => 'laboratorio']);
    $nutri = BlogCategory::factory()->create(['name' => 'Nutrición', 'slug' => 'nutricion']);
    $author = BlogAuthorProfile::factory()->create();

    $contentMatch = blogPublishedArticle([
        'title' => 'Consejos antes de acudir a tu cita',
        'excerpt' => 'Recomendaciones generales para pacientes.',
        'content' => [
            'version' => 1,
            'blocks' => [
                ['id' => 'p1', 'type' => 'paragraph', 'data' => ['text' => 'Recuerda mantener **ayuno** de 8 horas antes de tu toma de muestra.']],
            ],
        ],
    ], $author, $lab);

    $titleMatch = blogPublishedArticle([
        'title' => 'Ayuno para estudios de sangre',
        'excerpt' => 'Guía completa de preparación.',
    ], $author, $lab);

    $otherTopic = blogPublishedArticle([
        'title' => 'Ayuno intermitente y alimentación',
        'excerpt' => 'Qué dice la evidencia sobre el ayuno.',
    ], $author, $nutri);

    // Sin filtro de tema: coincidencia en título va antes que coincidencia solo en contenido
    $res = $this->getJson(route('blog.search.suggestions', ['q' => 'ayuno']))
        ->assertOk();

    $ids = collect($res->json('articles'))->pluck('id')->all();
    expect($res->json('total_matches'))->toBe(3);
    expect($ids[0])->toBeIn([$titleMatch->id, $otherTopic->id]);
    expect(array_search($contentMatch->id, $ids, true))->toBeGreaterThan(0);

    // Con filtro de tema: solo artículos del tema indicado
    $filtered = $this->getJson(route('blog.search.suggestions', ['q' => 'ayuno', 'topic' => 'nutricion']))
        ->assertOk();

    expect($filtered->json('total_matches'))->toBe(1);
    expect($filtered->json('articles.0.id'))->toBe($otherTopic->id);
});

it('expands Spanish health synonyms and marks synonym-only matches', function () {
    $cat = BlogCategory::factory()->create(['name' => 'Prevención', 'slug' => 'prevencion']);
    $author = BlogAuthorProfile::factory()->create();

    $glucoseArticle = blogPublishedArticle([
        'title' => 'Cómo controlar tus niveles de glucosa y prevenir diabetes',
        'excerpt' => 'Indicadores clave de hemoglobina glucosilada.',
    ], $author, $cat);

    $hypertensionArticle = blogPublishedArticle([
        'title' => 'Guía práctica sobre hipertensión y cuidado cardiovascular',
        'excerpt' => 'Hábitos diarios para proteger tu salud.',
    ], $author, $cat);

    $sugarRes = $this->getJson(route('blog.search.suggestions', ['q' => 'azúcar']))
        ->assertOk();

    expect($sugarRes->json('synonym_terms'))->toContain('glucosa', 'diabetes');
    expect($sugarRes->json('total_matches'))->toBe(1);
    expect($sugarRes->json('articles.0.id'))->toBe($glucoseArticle->id);
    expect($sugarRes->json('articles.0.matched_via_synonym'))->toBeTrue();

    $bpRes = $this->getJson(route('blog.search.suggestions', ['q' => 'presion alta']))
        ->assertOk();

    expect($bpRes->json('synonym_terms'))->toContain('hipertensión');
    expect($bpRes->json('articles.0.id'))->toBe($hypertensionArticle->id);
    expect($bpRes->json('articles.0.matched_via_synonym'))->toBeTrue();
});

it('logs page searches without duplicating on pagination and tracks suggestion clicks', function () {
    $cat = BlogCategory::factory()->create(['name' => 'Laboratorio', 'slug' => 'laboratorio']);
    $author = BlogAuthorProfile::factory()->create();

    $published = blogPublishedArticle([
        'title' => 'Perfil lipídico y colesterol total',
    ], $author, $cat);

    $draft = BlogArticle::factory()->create([
        'title' => 'Borrador de colesterol',
        'blog_author_profile_id' => $author->id,
        'blog_category_id' => $cat->id,
    ]);

    // Primera página registra búsqueda
    $this->get(route('blog.index', ['q' => 'colesterol']))->assertOk();
    expect(BlogSearchLog::query()->where('normalized_query', 'colesterol')->where('source', 'page')->count())->toBe(1);

    // Página 2 NO duplica el registro
    $this->get(route('blog.articles', ['q' => 'colesterol', 'page' => 2]))->assertOk();
    expect(BlogSearchLog::query()->where('normalized_query', 'colesterol')->where('source', 'page')->count())->toBe(1);

    // Clic desde sugerencia registra clicked_article_id y source
    $this->postJson(route('blog.search.click'), [
        'query' => 'colesterol',
        'article_id' => $published->id,
        'topic_slug' => 'laboratorio',
        'source' => 'modal',
        'results_count' => 1,
    ])->assertCreated()->assertJson(['ok' => true]);

    expect(
        BlogSearchLog::query()
            ->where('clicked_article_id', $published->id)
            ->where('source', 'modal')
            ->exists()
    )->toBeTrue();

    // Borrador no se puede registrar como clic público
    $this->postJson(route('blog.search.click'), [
        'query' => 'colesterol',
        'article_id' => $draft->id,
        'source' => 'autocomplete',
    ])->assertNotFound();
});

it('shows search analytics to blog admins, blocks unauthorized users, and prefills article title', function () {
    $article = blogPublishedArticle(['title' => 'Guía de glucosa en sangre']);

    BlogSearchLog::query()->create([
        'query' => 'glucosa',
        'normalized_query' => 'glucosa',
        'results_count' => 2,
        'source' => BlogSearchLog::SOURCE_PAGE,
    ]);
    BlogSearchLog::query()->create([
        'query' => 'Glucosa',
        'normalized_query' => 'glucosa',
        'results_count' => 2,
        'source' => BlogSearchLog::SOURCE_AUTOCOMPLETE,
        'clicked_article_id' => $article->id,
    ]);
    BlogSearchLog::query()->create([
        'query' => 'alergia estacional',
        'normalized_query' => 'alergia estacional',
        'results_count' => 0,
        'source' => BlogSearchLog::SOURCE_PAGE,
    ]);

    // Registro antiguo fuera de 7 días
    $old = BlogSearchLog::query()->create([
        'query' => 'termino antiguo',
        'normalized_query' => 'termino antiguo',
        'results_count' => 0,
        'source' => BlogSearchLog::SOURCE_PAGE,
    ]);
    $old->forceFill(['created_at' => now()->subDays(45)])->save();

    // Escritor sin blog.manage.all no puede ver analítica
    blogWriter();
    $this->get(route('admin.blog.search-analytics.index'))->assertForbidden();

    // Admin del blog sí ve KPIs, topQueries y brechas
    blogAdmin();
    $this->get(route('admin.blog.search-analytics.index', ['days' => 7]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Blog/SearchAnalytics/Index')
            ->where('days', 7)
            ->where('kpis.total_searches', 3)
            ->where('kpis.unique_terms', 2)
            ->where('kpis.zero_result_count', 1)
            ->where('kpis.direct_clicks', 1)
            ->has('topQueries', 2)
            ->has('zeroResultQueries', 1)
            ->where('zeroResultQueries.0.normalized_query', 'alergia estacional')
        );

    // En 90 días sí aparece el término antiguo
    $this->get(route('admin.blog.search-analytics.index', ['days' => 90]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('days', 90)
            ->where('kpis.total_searches', 4)
            ->has('zeroResultQueries', 2)
        );

    // Prefill de título al crear artículo desde una brecha sin resultados
    $this->get(route('admin.blog.articles.create', ['title' => 'Alergia estacional']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/Blog/Articles/Edit')
            ->where('initialTitle', 'Alergia estacional')
        );
});
