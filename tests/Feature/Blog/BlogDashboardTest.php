<?php

use App\Models\BlogArticle;
use App\Models\BlogArticleEvent;
use App\Models\BlogComment;
use App\Models\BlogSearchLog;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Auth\Middleware\RequirePassword;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
});

it('shows the blog dashboard with real KPIs, alerts and navigation groups to a blog admin', function () {
    blogAdmin();

    $published = blogPublishedArticle(['cover_media_id' => null]);
    BlogArticle::factory()->create(['title' => 'Borrador']);

    foreach (range(1, 3) as $i) {
        BlogArticleEvent::query()->create([
            'blog_article_id' => $published->id,
            'event_type' => BlogArticleEvent::EVENT_VIEW,
            'visitor_token' => 'visitor-'.$i,
            'occurred_at' => now()->subDays(2),
        ]);
    }
    BlogArticleEvent::query()->create([
        'blog_article_id' => $published->id,
        'event_type' => BlogArticleEvent::EVENT_VIEW,
        'visitor_token' => 'visitor-old',
        'occurred_at' => now()->subDays(40),
    ]);

    BlogComment::query()->create([
        'blog_article_id' => $published->id,
        'author_name' => 'Laura Méndez',
        'body' => 'Muy útil, gracias.',
        'status' => BlogComment::STATUS_PENDING,
    ]);
    BlogComment::query()->create([
        'blog_article_id' => $published->id,
        'author_name' => 'Carlos',
        'body' => 'Aprobado.',
        'status' => BlogComment::STATUS_APPROVED,
    ]);

    NewsletterSubscriber::query()->create(['email' => 'visitante@example.com', 'status' => 'active', 'subscribed_at' => now()]);
    NewsletterSubscriber::query()->create(['email' => 'usuario@example.com', 'status' => 'active', 'user_id' => User::factory()->create()->id, 'subscribed_at' => now()]);
    NewsletterSubscriber::query()->create(['email' => 'baja@example.com', 'status' => 'unsubscribed', 'subscribed_at' => now()]);

    BlogSearchLog::query()->create([
        'query' => 'ayuno para glucosa',
        'normalized_query' => 'ayuno para glucosa',
        'results_count' => 0,
        'source' => 'page',
    ]);

    $this->get(route('admin.blog.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Blog/Dashboard')
            ->where('capabilities.manageAll', true)
            ->where('articles.published', 1)
            ->where('articles.draft', 1)
            ->where('views.value', 3)
            ->where('views.previous', 1)
            ->where('pendingComments', 1)
            ->where('subscribers.active', 2)
            ->where('subscribers.registered', 1)
            ->where('subscribers.visitors', 1)
            ->has('trend')
            ->has('groups', 3)
            ->where('groups.0.key', 'content')
            ->where('groups.1.key', 'community')
            ->where('groups.2.key', 'analytics')
            ->where('attention', function ($items) {
                $keys = collect($items)->pluck('key')->all();

                return in_array('pending_comments', $keys, true)
                    && in_array('no_cover', $keys, true)
                    && in_array('zero_results', $keys, true);
            }));
});

it('lets a writer open the dashboard with only their own scope and sections', function () {
    $writer = blogWriter();
    BlogArticle::factory()->create(['title' => 'Propio', 'blog_author_profile_id' => blogProfileFor($writer)->id]);
    BlogArticle::factory()->create(['title' => 'Ajeno']);

    $response = $this->get(route('admin.blog.dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Blog/Dashboard')
            ->where('capabilities.manageAll', false)
            ->where('articles.total', 1)
            ->where('pendingComments', null)
            ->where('subscribers', null)
            ->has('groups', 1)
            ->where('groups.0.key', 'content'));

    $sections = $response->original->getData()['page']['props']['adminNavigation'] ?? [];
    $blog = collect($sections)->pluck('items')->flatten(1)->firstWhere('label', 'Educación en Salud');
    $labels = collect($blog['items'] ?? [])->pluck('label')->values()->all();

    expect($labels)->toBe(['Resumen', 'Contenido']);
});

it('shows the five grouped entries in the admin sidebar for blog admins', function () {
    blogAdmin();

    $response = $this->get(route('admin.blog.comments.index', ['status' => 'pending']))->assertOk();

    $sections = $response->original->getData()['page']['props']['adminNavigation'] ?? [];
    $blog = collect($sections)->pluck('items')->flatten(1)->firstWhere('label', 'Educación en Salud');
    $items = collect($blog['items'] ?? []);

    expect($items->pluck('label')->values()->all())
        ->toBe(['Resumen', 'Contenido', 'Home / Banners', 'Comunidad y Boletín', 'Analítica'])
        ->and($items->firstWhere('label', 'Comunidad y Boletín')['current'])->toBeTrue();
});

it('denies the dashboard to administrators without blog permissions and redirects guests', function () {
    $this->get(route('admin.blog.dashboard'))->assertRedirect(route('login'));

    blogAdministratorUser(['administrators.manage']);
    $this->get(route('admin.blog.dashboard'))->assertForbidden();
});

it('keeps every existing blog admin section reachable', function () {
    blogAdmin();

    foreach ([
        'admin.blog.articles.index',
        'admin.blog.articles.create',
        'admin.blog.categories.index',
        'admin.blog.authors.index',
        'admin.blog.home.edit',
        'admin.blog.comments.index',
        'admin.blog.subscribers.index',
        'admin.blog.newsletter-emails.index',
        'admin.blog.analytics.index',
        'admin.blog.search-analytics.index',
    ] as $name) {
        $this->get(route($name))->assertOk();
    }

    $this->get(route('admin.blog.articles.index', ['feature' => 'no_cover', 'status' => 'live']))->assertOk();
});
