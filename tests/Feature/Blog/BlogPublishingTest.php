<?php

use App\Enums\BlogArticleStatus;
use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\BlogSlugRedirect;
use App\Models\LaboratoryTest;
use Illuminate\Auth\Middleware\RequirePassword;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
});

it('saves incomplete drafts and validates required fields only on publish', function () {
    blogWriter();

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['title' => '', 'excerpt' => '', 'blocks' => []]))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $draft = BlogArticle::latest('id')->first();
    expect($draft->status)->toBe(BlogArticleStatus::Draft)
        ->and($draft->slug)->toStartWith('borrador-')
        ->and($draft->published_at)->toBeNull();

    $this->put(route('admin.blog.articles.update', $draft), blogArticlePayload(['title' => '', 'excerpt' => '', 'blocks' => [], 'action' => 'publish']))
        ->assertSessionHasErrors(['title', 'excerpt', 'blog_category_id', 'slug', 'blocks']);

    expect($draft->fresh()->status)->toBe(BlogArticleStatus::Draft);
});

it('publishes, shows the article consistently and removes it when unpublished', function () {
    $writer = blogWriter();
    $category = BlogCategory::factory()->create(['name' => 'Prevención', 'slug' => 'prevencion']);

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blog_category_id' => $category->id]))->assertRedirect();
    $article = BlogArticle::latest('id')->first();
    expect($article->slug)->toBe('como-prepararte-para-tu-quimica-sanguinea');

    // Borrador: no es público.
    auth()->logout();
    $this->get(route('blog.show', $article->slug))->assertNotFound();
    $this->get(route('blog.index'))->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));

    $this->actingAs($writer);
    $this->put(route('admin.blog.articles.update', $article), blogArticlePayload([
        'slug' => $article->slug,
        'blog_category_id' => $category->id,
        'action' => 'publish',
    ]))->assertSessionHasNoErrors()->assertRedirect();

    $article->refresh();
    expect($article->status)->toBe(BlogArticleStatus::Published)
        ->and($article->published_at)->not->toBeNull()
        ->and($article->first_published_at)->not->toBeNull()
        ->and($article->published_by_administrator_id)->toBe($writer->administrator->id);

    auth()->logout();
    $this->get(route('blog.show', $article->slug))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Blog/Show')->where('article.title', $article->title));
    $this->get(route('blog.index'))->assertInertia(fn (Assert $page) => $page
        ->has('articles.data', 1)
        ->where('articles.data.0.url', route('blog.show', $article->slug)));
    $this->get(route('blog.category', 'prevencion'))->assertInertia(fn (Assert $page) => $page->has('articles.data', 1));
    $this->get(route('sitemap'))->assertOk()->assertSee(route('blog.show', $article->slug), false);

    // Retirar del sitio: vuelve a borrador y desaparece de todas las superficies.
    $this->actingAs($writer);
    $this->post(route('admin.blog.articles.unpublish', $article))->assertRedirect();
    expect($article->fresh()->status)->toBe(BlogArticleStatus::Draft);

    auth()->logout();
    $this->get(route('blog.show', $article->slug))->assertNotFound();
    $this->get(route('blog.index'))->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));
    $this->get(route('blog.category', 'prevencion'))->assertInertia(fn (Assert $page) => $page->has('articles.data', 0));
    $this->get(route('sitemap'))->assertDontSee(route('blog.show', $article->slug), false);
});

it('does not show articles scheduled in the future', function () {
    $article = blogPublishedArticle(['published_at' => now()->addDay()]);

    $this->get(route('blog.show', $article->slug))->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee($article->slug, false);
});

it('protects previews and marks them noindex and no-store', function () {
    $writer = blogWriter(false);
    $draft = BlogArticle::factory()->create(['blog_author_profile_id' => blogProfileFor($writer)->id, 'title' => 'Borrador secreto']);

    $this->get(route('admin.blog.articles.preview', $draft))->assertRedirect(route('login'));

    blogWriter(); // otro escritor
    $this->get(route('admin.blog.articles.preview', $draft))->assertForbidden();

    $this->actingAs($writer);
    $response = $this->get(route('admin.blog.articles.preview', $draft))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive')
        ->assertSee('Borrador secreto', false)
        ->assertSee('noindex', false);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');

    blogAdmin();
    $this->get(route('admin.blog.articles.preview', $draft))->assertOk();
});

it('keeps the URL when the title of a published article changes', function () {
    blogAdmin();
    $article = blogPublishedArticle(['title' => 'Título original', 'slug' => 'titulo-original']);

    $this->put(route('admin.blog.articles.update', $article), blogArticlePayload([
        'title' => 'Un título completamente nuevo',
        'slug' => '',
        'blog_category_id' => $article->blog_category_id,
    ]))->assertSessionHasNoErrors();

    expect($article->fresh()->slug)->toBe('titulo-original');
});

it('redirects old slugs with 301 without chains and hides them after unpublish', function () {
    $admin = blogAdmin();
    $article = blogPublishedArticle(['slug' => 'slug-a']);
    $update = fn (string $slug) => $this->put(route('admin.blog.articles.update', $article), blogArticlePayload([
        'slug' => $slug,
        'blog_category_id' => $article->blog_category_id,
    ]))->assertSessionHasNoErrors();

    $update('slug-b');
    $update('slug-c');

    auth()->logout();
    $this->get('/educacion-en-salud/slug-a')->assertStatus(301)->assertRedirect(route('blog.show', 'slug-c'));
    $this->get('/educacion-en-salud/slug-b')->assertStatus(301)->assertRedirect(route('blog.show', 'slug-c'));
    $this->get('/educacion-en-salud/slug-c')->assertOk();

    // Colisión: el slug histórico está reservado para otro artículo.
    $this->actingAs($admin);
    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['slug' => 'slug-a']))->assertSessionHasErrors('slug');

    // Volver a un slug anterior elimina su redirección (sin bucles).
    $update('slug-a');
    expect(BlogSlugRedirect::where('subject_type', BlogSlugRedirect::ARTICLE)->where('old_slug', 'slug-a')->exists())->toBeFalse();
    auth()->logout();
    $this->get('/educacion-en-salud/slug-c')->assertStatus(301)->assertRedirect(route('blog.show', 'slug-a'));

    // Retirado: ni la URL vigente ni las anteriores revelan contenido.
    $this->actingAs($admin);
    $this->post(route('admin.blog.articles.unpublish', $article));
    auth()->logout();
    $this->get('/educacion-en-salud/slug-a')->assertNotFound();
    $this->get('/educacion-en-salud/slug-b')->assertNotFound()->assertDontSee($article->title);
    $this->get('/educacion-en-salud/slug-c')->assertNotFound();
});

it('redirects old category slugs with 301 and hides inactive categories', function () {
    blogAdmin();
    $category = BlogCategory::factory()->create(['name' => 'Salud', 'slug' => 'salud']);
    blogPublishedArticle([], null, $category);

    $this->put(route('admin.blog.categories.update', $category), ['name' => 'Salud', 'slug' => 'salud-general', 'is_active' => true])->assertSessionHasNoErrors();

    $this->get('/educacion-en-salud/categoria/salud')->assertStatus(301)->assertRedirect(route('blog.category', 'salud-general'));

    $this->put(route('admin.blog.categories.update', $category), ['name' => 'Salud', 'slug' => 'salud-general', 'is_active' => false]);
    $this->get('/educacion-en-salud/categoria/salud-general')->assertNotFound();
    $this->get('/educacion-en-salud/categoria/salud')->assertNotFound();
});

it('persists block order on save and reopen, and renders it in that order', function () {
    blogAdmin();
    $category = BlogCategory::factory()->create();
    $blocks = [
        ['id' => 'b3', 'type' => 'quote', 'data' => ['text' => 'Tercero primero', 'cite' => 'Fuente']],
        ['id' => 'b1', 'type' => 'heading', 'data' => ['text' => 'Encabezado', 'level' => 3]],
        ['id' => 'b2', 'type' => 'list', 'data' => ['style' => 'ordered', 'items' => ['Uno', 'Dos']]],
        ['id' => 'b4', 'type' => 'embed', 'data' => ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'caption' => '']],
        ['id' => 'b5', 'type' => 'paragraph', 'data' => ['text' => 'Cierre']],
    ];

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blocks' => $blocks, 'blog_category_id' => $category->id, 'action' => 'publish']))
        ->assertSessionHasNoErrors();
    $article = BlogArticle::latest('id')->first();

    $this->get(route('admin.blog.articles.edit', $article))
        ->assertInertia(fn (Assert $page) => $page
            ->where('article.blocks.0.id', 'b3')
            ->where('article.blocks.1.id', 'b1')
            ->where('article.blocks.2.id', 'b2')
            ->where('article.blocks.3.data.url', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ')
            ->where('article.blocks.4.id', 'b5'));

    $reordered = [$blocks[4], $blocks[0], $blocks[1], $blocks[2], $blocks[3]];
    $this->put(route('admin.blog.articles.update', $article), blogArticlePayload(['slug' => $article->slug, 'blocks' => $reordered, 'blog_category_id' => $category->id]))
        ->assertSessionHasNoErrors();

    expect(collect($article->fresh()->blocks())->pluck('id')->all())->toBe(['b5', 'b3', 'b1', 'b2', 'b4']);

    auth()->logout();
    $this->get(route('blog.show', $article->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('article.blocks.0.type', 'paragraph')
            ->where('article.blocks.1.type', 'quote')
            ->where('article.blocks.2.type', 'heading')
            ->where('article.blocks.2.level', 3)
            ->where('article.blocks.3.type', 'list')
            ->where('article.blocks.4.type', 'embed')
            ->where('article.blocks.4.provider', 'youtube'))
        ->assertSeeInOrder(['Cierre', 'Tercero primero', 'Encabezado', 'Uno', 'Dos'], false);
});

it('sanitizes rich text server side', function () {
    blogAdmin();

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blocks' => [
        ['id' => 'p1', 'type' => 'paragraph', 'data' => ['text' => "Hola <script>alert(1)</script> [clic](javascript:alert(1)) <img src=x onerror=alert(1)> **bien**"]],
    ]]))->assertSessionHasNoErrors();

    $article = BlogArticle::latest('id')->first();
    $html = app(\App\Services\Blog\BlogContentRenderer::class)->render($article->blocks(), true)[0]['html'];

    expect($html)->not->toContain('<script')
        ->not->toContain('javascript:')
        ->not->toContain('onerror')
        ->toContain('<strong>bien</strong>');
});

it('renders a valid internal CTA to a real catalog product', function () {
    blogAdmin();
    $category = BlogCategory::factory()->create();
    $test = LaboratoryTest::factory()->create(['name' => 'Química sanguínea 6 elementos']);

    $this->post(route('admin.blog.articles.store'), blogArticlePayload([
        'blog_category_id' => $category->id,
        'action' => 'publish',
        'blocks' => [
            ['id' => 'p1', 'type' => 'paragraph', 'data' => ['text' => 'Texto']],
            ['id' => 'c1', 'type' => 'cta', 'data' => ['label' => 'Agenda tu estudio', 'text' => 'Desde casa', 'target' => ['type' => 'laboratory_test', 'id' => $test->id]]],
            ['id' => 'c2', 'type' => 'cta', 'data' => ['label' => 'Conoce la membresía', 'text' => '', 'target' => ['type' => 'membership']]],
        ],
    ]))->assertSessionHasNoErrors();

    $article = BlogArticle::latest('id')->first();
    auth()->logout();

    $this->get(route('blog.show', $article->slug))
        ->assertInertia(fn (Assert $page) => $page
            ->where('article.blocks.1.href', route('laboratory-tests.test', $test, false))
            ->where('article.blocks.1.label', 'Agenda tu estudio')
            ->where('article.blocks.2.href', route('medical-attention', [], false)));

    $this->get(route('laboratory-tests.test', $test, false))->assertSuccessful();
});

it('rejects invalid CTA destinations and non allowlisted embeds', function (array $block, string $errorKey) {
    blogAdmin();

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blocks' => [$block]]))
        ->assertSessionHasErrors($errorKey);

    expect(BlogArticle::count())->toBe(0);
})->with([
    'external url' => [['id' => 'c', 'type' => 'cta', 'data' => ['label' => 'X', 'target' => ['type' => 'path', 'path' => 'https://evil.example.com/phish']]], 'blocks.0.target'],
    'protocol relative' => [['id' => 'c', 'type' => 'cta', 'data' => ['label' => 'X', 'target' => ['type' => 'path', 'path' => '//evil.example.com']]], 'blocks.0.target'],
    'unknown route' => [['id' => 'c', 'type' => 'cta', 'data' => ['label' => 'X', 'target' => ['type' => 'path', 'path' => '/admin/administrators']]], 'blocks.0.target'],
    'missing product' => [['id' => 'c', 'type' => 'cta', 'data' => ['label' => 'X', 'target' => ['type' => 'laboratory_test', 'id' => 999999]]], 'blocks.0.target'],
    'unknown type' => [['id' => 'c', 'type' => 'cta', 'data' => ['label' => 'X', 'target' => ['type' => 'javascript']]], 'blocks.0.target'],
    'vimeo embed' => [['id' => 'e', 'type' => 'embed', 'data' => ['url' => 'https://vimeo.com/123456']], 'blocks.0.url'],
    'fake youtube host' => [['id' => 'e', 'type' => 'embed', 'data' => ['url' => 'https://youtube.com.evil.example/watch?v=dQw4w9WgXcQ']], 'blocks.0.url'],
    'unknown block' => [['id' => 'x', 'type' => 'html', 'data' => ['html' => '<script></script>']], 'blocks.0'],
]);
