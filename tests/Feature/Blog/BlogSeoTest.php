<?php

use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use Illuminate\Auth\Middleware\RequirePassword;

require_once __DIR__.'/helpers.php';

it('serves title, meta, canonical, JSON-LD and the main content in the initial HTML', function () {
    $author = BlogAuthorProfile::factory()->create(['display_name' => 'Dr. Luis Pérez', 'slug' => 'luis-perez']);
    $category = BlogCategory::factory()->create(['name' => 'Laboratorio', 'slug' => 'laboratorio']);
    $article = blogPublishedArticle([
        'title' => 'Qué mide la biometría hemática',
        'slug' => 'que-mide-la-biometria-hematica',
        'excerpt' => 'Una guía clara sobre el estudio más solicitado.',
        'seo_title' => 'Biometría hemática: qué mide',
        'seo_description' => 'Descubre qué mide la biometría hemática y cómo prepararte.',
        'content' => ['version' => 1, 'blocks' => [
            ['id' => 'h', 'type' => 'heading', 'data' => ['text' => 'Glóbulos rojos', 'level' => 2]],
            ['id' => 'p', 'type' => 'paragraph', 'data' => ['text' => 'La hemoglobina transporta oxígeno.']],
        ]],
    ], $author, $category);

    $html = $this->get('/educacion-en-salud/que-mide-la-biometria-hematica')->assertOk()->getContent();

    expect($html)
        ->toContain('<title inertia>Biometría hemática: qué mide | Educación en Salud Famedic</title>')
        ->toContain('<meta name="description" content="Descubre qué mide la biometría hemática y cómo prepararte.">')
        ->toContain('<link rel="canonical" href="'.route('blog.show', $article->slug).'">')
        ->toContain('<meta property="og:type" content="article">')
        ->toContain('<meta property="og:title" content="Biometría hemática: qué mide | Educación en Salud Famedic">')
        ->toContain('"@type":"BlogPosting"')
        ->toContain('<h1')
        ->toContain('Qué mide la biometría hemática')
        ->toContain('Glóbulos rojos')
        ->toContain('La hemoglobina transporta oxígeno.')
        ->toContain('Dr. Luis Pérez')
        ->toContain('data-server-fallback="blog"')
        ->not->toContain('noindex');
});

it('serves the listing and category content without JavaScript', function () {
    $category = BlogCategory::factory()->create(['name' => 'Bienestar', 'slug' => 'bienestar']);
    blogPublishedArticle(['title' => 'Dormir bien protege tu corazón'], null, $category);
    BlogArticle::factory()->create(['title' => 'Borrador oculto', 'blog_category_id' => $category->id]);

    $index = $this->get('/educacion-en-salud')->assertOk()->getContent();
    expect($index)->toContain('Dormir bien protege tu corazón')
        ->toContain('<link rel="canonical" href="'.route('blog.index').'">')
        ->toContain('href="'.route('blog.category', 'bienestar').'"')
        ->not->toContain('Borrador oculto');

    $categoryHtml = $this->get('/educacion-en-salud/categoria/bienestar')->assertOk()->getContent();
    expect($categoryHtml)->toContain('Bienestar')->toContain('Dormir bien protege tu corazón')->not->toContain('Borrador oculto');
});

it('shows empty states when there are no articles', function () {
    $this->get('/educacion-en-salud')->assertOk()->assertSee('Aún no hay artículos publicados', false);
});

it('links to the public author profile only when it is active and exposes no private data', function () {
    $writer = blogWriter(false);
    $profile = blogProfileFor($writer);
    $profile->update(['slug' => 'ana-ruiz', 'bio' => 'Médica general.']);
    $article = blogPublishedArticle(['slug' => 'nota-ana'], $profile);

    $html = $this->get('/educacion-en-salud/autor/ana-ruiz')->assertOk()->getContent();
    expect($html)->toContain('Dra. Ana Ruiz')->toContain('Médica general.')
        ->not->toContain($writer->email);

    $this->get('/educacion-en-salud/nota-ana')->assertSee(route('blog.author', 'ana-ruiz'), false);

    $profile->update(['is_active' => false]);
    $this->get('/educacion-en-salud/autor/ana-ruiz')->assertNotFound();
    $this->get('/educacion-en-salud/nota-ana')->assertOk()->assertDontSee(route('blog.author', 'ana-ruiz'), false);
});

it('lists only canonical public blog URLs in the sitemap', function () {
    $category = BlogCategory::factory()->create(['slug' => 'visible-cat']);
    $inactive = BlogCategory::factory()->inactive()->create(['slug' => 'oculta-cat']);
    $visible = blogPublishedArticle(['slug' => 'visible-uno'], null, $category);
    BlogArticle::factory()->create(['slug' => 'borrador-dos', 'blog_category_id' => $category->id]);
    blogPublishedArticle(['slug' => 'en-inactiva'], null, $inactive);

    $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
    expect($this->get('/sitemap.xml')->headers->get('Content-Type'))->toStartWith('application/xml');

    expect($xml)->toContain('<loc>'.route('blog.index').'</loc>')
        ->toContain('<loc>'.route('blog.show', 'visible-uno').'</loc>')
        ->toContain('<loc>'.route('blog.category', 'visible-cat').'</loc>')
        ->toContain('<loc>'.route('blog.show', 'en-inactiva').'</loc>')
        ->not->toContain('borrador-dos')
        ->not->toContain('oculta-cat');
});

it('marks previews as noindex in the HTML', function () {
    $this->withoutMiddleware(RequirePassword::class);
    blogAdmin();
    $draft = BlogArticle::factory()->create(['title' => 'Pendiente de revisión']);

    $this->get(route('admin.blog.articles.preview', $draft))
        ->assertOk()
        ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
        ->assertSee('Vista previa', false);
});
