<?php

use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\BlogHomeSetting;
use App\Models\BlogMedia;
use App\Models\NewsletterSubscriber;
use App\Services\Blog\HealthEducationHome;
use Database\Seeders\HealthEducationSeeder;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
    Storage::fake('public');
    config()->set('blog.cloudinary.cloud_name', null);
    config()->set('blog.cloudinary.api_key', null);
    config()->set('blog.cloudinary.api_secret', null);
});

it('redirects legacy blog urls to educacion en salud', function () {
    $this->get('/blog')->assertRedirect('/educacion-en-salud')->assertStatus(301);
    $this->get('/blog/mi-articulo')->assertRedirect('/educacion-en-salud/mi-articulo')->assertStatus(301);
});

it('renders the editable home with defaults when nothing is saved', function () {
    $category = BlogCategory::factory()->create(['icon' => 'apple', 'color' => 'green']);
    blogPublishedArticle(['title' => 'Comer mejor'], null, $category);

    $this->get(route('blog.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Blog/Index')
            ->where('mode', 'index')
            ->where('home.hero_badge', 'Educación en Salud')
            ->where('home.newsletter_button', 'Suscribirme')
            ->has('recommended', 1)
            ->where('topics.0.icon', 'apple')
            ->where('topics.0.color', 'green'));
});

it('searches articles and filters by topic', function () {
    $nutrition = BlogCategory::factory()->create(['slug' => 'nutricion', 'name' => 'Nutrición']);
    $other = BlogCategory::factory()->create(['slug' => 'bienestar', 'name' => 'Bienestar']);
    blogPublishedArticle(['title' => 'Alimentación saludable', 'slug' => 'alimentacion'], null, $nutrition);
    blogPublishedArticle(['title' => 'Dormir mejor', 'slug' => 'dormir'], null, $other);

    $this->get(route('blog.index', ['q' => 'aliment']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('mode', 'articles')->has('articles.data', 1)->where('articles.data.0.slug', 'alimentacion'));

    $this->get(route('blog.articles', ['tema' => 'bienestar']))
        ->assertInertia(fn (Assert $page) => $page->has('articles.data', 1)->where('articles.data.0.slug', 'dormir'));
});

it('subscribes to the newsletter idempotently', function () {
    $this->from(route('blog.index'))
        ->post(route('blog.newsletter.subscribe'), ['name' => 'Lector de prueba', 'email' => 'Ana@Example.com', 'source' => 'health_education_home'])
        ->assertRedirect(route('blog.index'))
        ->assertSessionHas('newsletter.status', 'success');

    $this->from(route('blog.index'))
        ->post(route('blog.newsletter.subscribe'), ['name' => 'Lector de prueba', 'email' => 'ana@example.com'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('newsletter.message', 'Ya estabas suscrito: seguirás recibiendo nuestros consejos de salud.');

    expect(NewsletterSubscriber::count())->toBe(1)
        ->and(NewsletterSubscriber::first())->email->toBe('ana@example.com')->status->toBe('active');
});

it('reactivates an unsubscribed email and validates input', function () {
    NewsletterSubscriber::create(['email' => 'luis@example.com', 'status' => 'unsubscribed', 'subscribed_at' => now()->subYear(), 'unsubscribed_at' => now()]);

    $this->post(route('blog.newsletter.subscribe'), ['name' => 'Lector de prueba', 'email' => 'luis@example.com'])->assertSessionHasNoErrors();
    expect(NewsletterSubscriber::first())->status->toBe('active')->unsubscribed_at->toBeNull();

    $this->post(route('blog.newsletter.subscribe'), ['name' => 'Lector de prueba', 'email' => 'no-es-correo'])
        ->assertSessionHasErrorsIn('newsletter', ['email']);
});

it('ignores honeypot submissions', function () {
    $this->post(route('blog.newsletter.subscribe'), ['name' => 'Lector de prueba', 'email' => 'bot@example.com', 'website' => 'http://spam'])
        ->assertSessionHas('newsletter.status', 'success');
    expect(NewsletterSubscriber::count())->toBe(0);
});

it('rate limits newsletter submissions per ip', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('blog.newsletter.subscribe'), ['name' => 'Lector de prueba', 'email' => "user{$i}@example.com"])->assertSessionHasNoErrors();
    }
    $this->post(route('blog.newsletter.subscribe'), ['name' => 'Lector de prueba', 'email' => 'user6@example.com'])
        ->assertSessionHasErrorsIn('newsletter', ['email']);
    expect(NewsletterSubscriber::count())->toBe(5);
});

it('lets blog admins list, filter, export, unsubscribe and delete subscribers', function () {
    blogAdmin();
    $a = NewsletterSubscriber::create(['email' => 'a@example.com', 'status' => 'active', 'subscribed_at' => now()]);
    NewsletterSubscriber::create(['email' => 'b@example.com', 'status' => 'unsubscribed', 'subscribed_at' => now()]);

    $this->get(route('admin.blog.subscribers.index', ['status' => 'active']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Blog/Subscribers/Index')
            ->has('subscribers.data', 1)
            ->where('counts.total', 2));

    $csv = $this->get(route('admin.blog.subscribers.export'))->assertOk()->streamedContent();
    expect($csv)->toContain('a@example.com')->toContain('b@example.com');

    $this->patch(route('admin.blog.subscribers.update', $a), ['status' => 'unsubscribed'])->assertRedirect();
    expect($a->fresh())->status->toBe('unsubscribed')->unsubscribed_at->not->toBeNull();

    $this->delete(route('admin.blog.subscribers.destroy', $a))->assertRedirect();
    expect(NewsletterSubscriber::count())->toBe(1);
});

it('forbids writers from subscribers and home settings', function () {
    blogWriter();

    $this->get(route('admin.blog.subscribers.index'))->assertForbidden();
    $this->get(route('admin.blog.home.edit'))->assertForbidden();
});

it('saves the editable home settings', function () {
    $user = blogAdmin();
    $article = blogPublishedArticle(['title' => 'Recomendado']);
    $media = BlogMedia::create([
        'public_id' => 'blog/uploads/hero.webp', 'kind' => 'image', 'resource_type' => 'image',
        'delivery_type' => BlogMedia::DELIVERY_LOCAL, 'status' => BlogMedia::STATUS_READY, 'format' => 'webp',
    ]);

    $this->put(route('admin.blog.home.update'), [
        'hero_title' => 'Cuida tu salud',
        'hero_highlight' => 'todos los días',
        'hero_media_id' => $media->id,
        'recommended_article_ids' => [$article->id, 999999],
        'article_cta_target' => ['type' => 'membership'],
    ])->assertRedirect(route('admin.blog.home.edit'))->assertSessionHasNoErrors();

    $settings = app(HealthEducationHome::class)->settings();
    expect($settings['hero_title'])->toBe('Cuida tu salud')
        ->and($settings['recommended_article_ids'])->toBe([$article->id])
        ->and(BlogHomeSetting::home()->hero_media_id)->toBe($media->id)
        ->and($media->fresh()->isReferenced())->toBeTrue();

    $this->get(route('blog.index'))->assertInertia(fn (Assert $page) => $page
        ->where('home.hero_title', 'Cuida tu salud')
        ->where('home.hero_image.url', route('blog.media.local', ['path' => 'blog/uploads/hero.webp'])));
});

it('uploads images locally when cloudinary is not configured', function () {
    blogAdmin();

    $response = $this->postJson(route('admin.blog.media.upload'), [
        'kind' => 'image',
        'file' => UploadedFile::fake()->image('foto.jpg', 1200, 800),
    ])->assertCreated();

    $media = BlogMedia::findOrFail($response->json('media.id'));
    expect($media->delivery_type)->toBe(BlogMedia::DELIVERY_LOCAL)->and($media->isReady())->toBeTrue();
    Storage::disk('public')->assertExists($media->public_id);

    $this->get(route('blog.media.local', ['path' => $media->public_id]))->assertOk();
    $this->get(route('blog.media.local', ['path' => 'blog/uploads/otro.jpg']))->assertNotFound();
});

it('duplicates an article as a draft', function () {
    blogAdmin();
    $article = blogPublishedArticle(['title' => 'Original', 'slug' => 'original']);

    $this->post(route('admin.blog.articles.duplicate', $article))->assertRedirect();

    $copy = BlogArticle::query()->where('slug', 'original-copia')->firstOrFail();
    expect($copy->title)->toBe('Original (copia)')->and($copy->status->value)->toBe('draft')->and($copy->published_at)->toBeNull();
});

it('seeds the health education module idempotently', function () {
    $this->seed(HealthEducationSeeder::class);
    $this->seed(HealthEducationSeeder::class);

    expect(BlogCategory::query()->whereIn('slug', ['prevencion', 'estudios-y-laboratorio', 'nutricion', 'bienestar', 'salud-general', 'salud-infantil', 'salud-mental'])->count())->toBe(7)
        ->and(BlogArticle::query()->publiclyVisible()->count())->toBe(7)
        ->and(BlogHomeSetting::home()->hero_media_id)->not->toBeNull();

    Storage::disk('public')->assertExists('health-education/hero-doctor.webp');

    $this->get(route('blog.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('recommended', 3)->has('topics', 7));

    $this->get(route('blog.show', '5-habitos-para-una-vida-mas-saludable'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Blog/Show')
            ->where('article.category.name', 'Bienestar')
            ->where('article.blocks.1.type', 'steps')
            ->has('article.blocks.1.items', 5)
            ->where('article.blocks.1.items.0.image.url', fn ($url) => str_contains($url, 'health-education/paso-alimentacion.webp'))
            ->has('related', 3));
});

it('validates steps and highlights blocks when saving an article', function () {
    $user = blogAdmin();
    $category = BlogCategory::factory()->create();

    $this->post(route('admin.blog.articles.store'), blogArticlePayload([
        'blog_category_id' => $category->id,
        'blocks' => [
            ['type' => 'highlights', 'data' => ['title' => '¿Por qué?', 'items' => [['icon' => 'no-existe', 'text' => 'Detecta a tiempo']]]],
            ['type' => 'steps', 'data' => ['items' => [['icon' => 'apple', 'title' => 'Come bien', 'text' => 'Frutas y verduras']]]],
        ],
    ]))->assertSessionHasNoErrors();

    $article = BlogArticle::query()->latest('id')->firstOrFail();
    expect($article->blocks()[0]['data']['items'][0]['icon'])->toBe('heart-pulse')
        ->and($article->blocks()[1]['data']['items'][0]['title'])->toBe('Come bien');
});
