<?php

use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\BlogHomeSetting;
use Illuminate\Auth\Middleware\RequirePassword;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
});

function indexIds(array $query = []): array
{
    $ids = [];
    test()->get(route('admin.blog.articles.index', $query))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$ids) {
            $ids = collect($page->toArray()['props']['articles']['data'])->pluck('id')->all();
        });

    return $ids;
}

it('keeps the legacy filters by title, status and category working', function () {
    blogAdmin();
    $cat = BlogCategory::factory()->create();
    $a = BlogArticle::factory()->create(['title' => 'Glucosa en ayuno', 'blog_category_id' => $cat->id]);
    $b = blogPublishedArticle(['title' => 'Presión arterial']);

    expect(indexIds(['search' => 'Glucosa']))->toBe([$a->id])
        ->and(indexIds(['status' => 'draft']))->toBe([$a->id])
        ->and(indexIds(['status' => 'published']))->toBe([$b->id])
        ->and(indexIds(['category' => $cat->id]))->toBe([$a->id]);
});

it('searches by slug and excerpt as well as title', function () {
    blogAdmin();
    $a = BlogArticle::factory()->create(['title' => 'Uno', 'slug' => 'guia-tiroides', 'excerpt' => 'Nada']);
    $b = BlogArticle::factory()->create(['title' => 'Dos', 'slug' => 'dos-articulo', 'excerpt' => 'Consejos sobre colesterol alto']);
    BlogArticle::factory()->create(['title' => 'Tres', 'slug' => 'tres-articulo', 'excerpt' => 'Otro tema']);

    expect(indexIds(['search' => 'tiroides']))->toBe([$a->id])
        ->and(indexIds(['search' => 'colesterol']))->toBe([$b->id]);
});

it('filters by author and combines filters', function () {
    blogAdmin();
    $author = BlogAuthorProfile::factory()->create();
    $cat = BlogCategory::factory()->create();
    $match = BlogArticle::factory()->create(['title' => 'Sueño reparador', 'blog_author_profile_id' => $author->id, 'blog_category_id' => $cat->id]);
    blogPublishedArticle(['title' => 'Sueño profundo', 'blog_author_profile_id' => $author->id, 'blog_category_id' => $cat->id]);
    BlogArticle::factory()->create(['title' => 'Sueño de otro autor', 'blog_category_id' => $cat->id]);

    expect(indexIds(['author' => $author->id]))->toHaveCount(2)
        ->and(indexIds(['author' => $author->id, 'status' => 'draft', 'category' => $cat->id, 'search' => 'Sueño']))->toBe([$match->id]);
});

it('separates scheduled articles from published ones and exposes display status', function () {
    blogAdmin();
    $live = blogPublishedArticle(['title' => 'Visible']);
    $scheduled = blogPublishedArticle(['title' => 'Futuro'], null, null);
    $scheduled->forceFill(['published_at' => now()->addWeek()])->save();
    $draft = BlogArticle::factory()->create(['title' => 'Borrador']);

    expect(indexIds(['status' => 'scheduled']))->toBe([$scheduled->id])
        ->and(indexIds(['status' => 'live']))->toBe([$live->id])
        ->and(indexIds(['status' => 'published']))->toHaveCount(2);

    $this->get(route('admin.blog.articles.index', ['sort' => 'title_asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('articles.data', fn ($rows) => collect($rows)->firstWhere('id', $scheduled->id)['display_status'] === 'scheduled'
                && collect($rows)->firstWhere('id', $live->id)['display_status'] === 'published'
                && collect($rows)->firstWhere('id', $draft->id)['display_status'] === 'draft'));
});

it('filters by cover, excerpt, category completeness and recommended articles', function () {
    $admin = blogAdmin();
    $withCover = BlogArticle::factory()->create(['cover_media_id' => blogReadyMedia($admin)->id]);
    $noCover = BlogArticle::factory()->create(['cover_media_id' => null, 'excerpt' => '']);
    $noCategory = BlogArticle::factory()->create(['blog_category_id' => null, 'cover_media_id' => blogReadyMedia($admin)->id]);
    $recommended = BlogArticle::factory()->create(['cover_media_id' => blogReadyMedia($admin)->id]);

    BlogHomeSetting::query()->updateOrCreate(['key' => BlogHomeSetting::HOME], ['settings' => ['recommended_article_ids' => [$recommended->id]]]);

    expect(indexIds(['feature' => 'no_cover']))->toBe([$noCover->id])
        ->and(indexIds(['feature' => 'with_cover']))->toEqualCanonicalizing([$withCover->id, $noCategory->id, $recommended->id])
        ->and(indexIds(['feature' => 'no_excerpt']))->toBe([$noCover->id])
        ->and(indexIds(['feature' => 'no_category']))->toBe([$noCategory->id])
        ->and(indexIds(['feature' => 'incomplete']))->toEqualCanonicalizing([$noCover->id, $noCategory->id])
        ->and(indexIds(['feature' => 'recommended']))->toBe([$recommended->id]);

    $this->get(route('admin.blog.articles.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.no_cover', 1)
            ->where('summary.recommended', 1)
            ->where('articles.data', fn ($rows) => collect($rows)->firstWhere('id', $recommended->id)['is_recommended'] === true
                && collect($rows)->firstWhere('id', $noCover->id)['missing'] === ['Sin portada', 'Sin extracto']));
});

it('sorts by title and publication date', function () {
    blogAdmin();
    $b = blogPublishedArticle(['title' => 'Beta'], null, null);
    $b->forceFill(['published_at' => now()->subDays(5)])->save();
    $a = blogPublishedArticle(['title' => 'Alfa'], null, null);
    $a->forceFill(['published_at' => now()->subDay()])->save();
    $c = BlogArticle::factory()->create(['title' => 'Gamma']);

    expect(indexIds(['sort' => 'title_asc']))->toBe([$a->id, $b->id, $c->id])
        ->and(indexIds(['sort' => 'title_desc']))->toBe([$c->id, $b->id, $a->id])
        ->and(indexIds(['sort' => 'published']))->toBe([$a->id, $b->id, $c->id]);
});

it('returns status counts that respect the other filters and the global summary', function () {
    blogAdmin();
    $cat = BlogCategory::factory()->create();
    BlogArticle::factory()->create(['blog_category_id' => $cat->id]);
    blogPublishedArticle([], null, $cat);
    $scheduled = blogPublishedArticle([], null, $cat);
    $scheduled->forceFill(['published_at' => now()->addDays(3)])->save();
    blogPublishedArticle();

    $this->get(route('admin.blog.articles.index', ['category' => $cat->id, 'status' => 'draft']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('articles.data', 1)
            ->where('statusCounts.all', 3)
            ->where('statusCounts.published', 2)
            ->where('statusCounts.live', 1)
            ->where('statusCounts.scheduled', 1)
            ->where('statusCounts.draft', 1)
            ->where('summary.total', 4)
            ->where('totalInScope', 4)
            ->where('filters.category', (string) $cat->id)
            ->where('filters.sort', 'updated')
            ->has('authors'));
});

it('scopes counts, summary and filters to the writer own articles', function () {
    $writer = blogWriter();
    $profile = blogProfileFor($writer);
    $own = BlogArticle::factory()->create(['blog_author_profile_id' => $profile->id]);
    $otherAuthor = BlogAuthorProfile::factory()->create();
    BlogArticle::factory()->create(['blog_author_profile_id' => $otherAuthor->id]);
    blogPublishedArticle();

    $this->get(route('admin.blog.articles.index', ['author' => $otherAuthor->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('articles.data', 0)
            ->where('summary.total', 1)
            ->where('statusCounts.all', 0)
            ->has('authors', 0));

    expect(indexIds())->toBe([$own->id]);
});

it('rejects invalid filter values', function () {
    blogAdmin();

    $this->get(route('admin.blog.articles.index', ['status' => 'archived']))->assertSessionHasErrors('status');
    $this->get(route('admin.blog.articles.index', ['sort' => 'random']))->assertSessionHasErrors('sort');
    $this->get(route('admin.blog.articles.index', ['feature' => 'random']))->assertSessionHasErrors('feature');
});

it('preserves filters in pagination links', function () {
    blogAdmin();
    BlogArticle::factory()->count(22)->create(['title' => 'Tema comun']);
    BlogArticle::factory()->create(['title' => 'Otro']);

    $this->get(route('admin.blog.articles.index', ['search' => 'comun', 'sort' => 'title_asc']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('articles.total', 22)
            ->where('articles.next_page_url', fn ($url) => str_contains($url, 'search=comun') && str_contains($url, 'sort=title_asc')));
});
