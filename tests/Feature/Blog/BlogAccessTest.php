<?php

use App\Models\BlogArticle;
use App\Models\BlogAuthorProfile;
use App\Models\BlogCategory;
use App\Models\Role;
use Illuminate\Auth\Middleware\RequirePassword;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
});

it('creates the Escritor role with blog permissions only', function () {
    $role = Role::where('name', 'Escritor')->first();

    expect($role)->not->toBeNull()
        ->and($role->permissions->pluck('name')->sort()->values()->all())
        ->toBe(['blog.manage', 'blog.manage.categories']);
});

it('lets a writer reach the blog and shows only the blog in the admin navigation', function () {
    blogWriter();

    $response = $this->get(route('admin.blog.articles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Blog/Articles/Index')
            ->where('capabilities.manageAll', false)
            ->where('capabilities.manageCategories', true));

    $sections = $response->original->getData()['page']['props']['adminNavigation'] ?? [];
    $labels = collect($sections)->pluck('items')->flatten(1)->pluck('label')->filter()->values()->all();

    expect($labels)->toBe(['Educación en Salud']);
});

it('keeps writers out of other admin modules', function () {
    blogWriter();

    $this->get(route('admin.administrators.index'))->assertForbidden();
    $this->get(route('admin.admin'))->assertRedirect(route('admin.blog.articles.index'));
});

it('denies the blog to administrators without blog permissions', function () {
    blogAdministratorUser(['administrators.manage']);

    $this->get(route('admin.blog.articles.index'))->assertForbidden();
    $this->post(route('admin.blog.articles.store'), blogArticlePayload())->assertForbidden();
});

it('redirects guests to login', function () {
    $this->get(route('admin.blog.articles.index'))->assertRedirect(route('login'));
});

it('scopes the article list to the writer own articles', function () {
    $writer = blogWriter();
    $own = BlogArticle::factory()->create(['title' => 'Propio', 'blog_author_profile_id' => blogProfileFor($writer)->id]);
    BlogArticle::factory()->create(['title' => 'Ajeno']);

    $this->get(route('admin.blog.articles.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('articles.data', 1)
            ->where('articles.data.0.id', $own->id));
});

it('rejects every operation of a writer on articles of other authors', function () {
    blogWriter();
    $other = BlogArticle::factory()->create();
    $published = blogPublishedArticle();

    $this->get(route('admin.blog.articles.edit', $other))->assertForbidden();
    $this->get(route('admin.blog.articles.preview', $other))->assertForbidden();
    $this->put(route('admin.blog.articles.update', $other), blogArticlePayload())->assertForbidden();
    $this->put(route('admin.blog.articles.update', $other), blogArticlePayload(['action' => 'publish']))->assertForbidden();
    $this->post(route('admin.blog.articles.unpublish', $published))->assertForbidden();
    $this->delete(route('admin.blog.articles.destroy', $other))->assertForbidden();

    expect($other->fresh()->title)->not->toBe(blogArticlePayload()['title'])
        ->and($published->fresh()->isPublished())->toBeTrue();
});

it('forces the writer own author profile even if another author is submitted', function () {
    $writer = blogWriter();
    $someoneElse = BlogAuthorProfile::factory()->create();

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blog_author_profile_id' => $someoneElse->id]))
        ->assertRedirect();

    $article = BlogArticle::latest('id')->first();

    expect($article->author->administrator_id)->toBe($writer->administrator->id)
        ->and($article->created_by_administrator_id)->toBe($writer->administrator->id);
});

it('lets the admin manage any article and assign its author', function () {
    blogAdmin();
    $article = BlogArticle::factory()->create();
    $author = BlogAuthorProfile::factory()->create();

    $this->get(route('admin.blog.articles.edit', $article))->assertOk();

    $this->put(route('admin.blog.articles.update', $article), blogArticlePayload([
        'slug' => $article->slug,
        'blog_author_profile_id' => $author->id,
    ]))->assertRedirect(route('admin.blog.articles.edit', $article));

    expect($article->fresh()->blog_author_profile_id)->toBe($author->id);
});

it('lets writers create and edit categories but only admins delete them', function () {
    blogWriter();

    $this->post(route('admin.blog.categories.store'), ['name' => 'Nutrición', 'slug' => '', 'description' => '', 'is_active' => true])
        ->assertRedirect();
    $category = BlogCategory::where('name', 'Nutrición')->firstOrFail();
    expect($category->slug)->toBe('nutricion');

    $this->put(route('admin.blog.categories.update', $category), ['name' => 'Nutrición y dieta', 'slug' => 'nutricion', 'is_active' => true])
        ->assertRedirect();
    $this->delete(route('admin.blog.categories.destroy', $category))->assertForbidden();

    expect($category->fresh()->name)->toBe('Nutrición y dieta');
});

it('lets writers edit only their own public profile', function () {
    $writer = blogWriter();
    $own = blogProfileFor($writer);
    $other = BlogAuthorProfile::factory()->create();

    $this->get(route('admin.blog.profile'))->assertRedirect(route('admin.blog.authors.edit', $own));
    $this->put(route('admin.blog.authors.update', $own), [
        'display_name' => 'Dra. Ana Ruiz',
        'headline' => 'Médica general',
        'bio' => 'Escribe sobre prevención.',
        'is_active' => false, // ignorado: sólo el admin puede desactivar
    ])->assertRedirect();
    $this->put(route('admin.blog.authors.update', $other), ['display_name' => 'Hack'])->assertForbidden();
    $this->get(route('admin.blog.authors.index'))->assertForbidden();

    expect($own->fresh())->headline->toBe('Médica general')->is_active->toBeTrue()
        ->and($other->fresh()->display_name)->not->toBe('Hack');
});

it('requires reassignment before deleting a category or profile with articles', function () {
    blogAdmin();
    $category = BlogCategory::factory()->create();
    $target = BlogCategory::factory()->create();
    $article = BlogArticle::factory()->create(['blog_category_id' => $category->id]);

    $this->delete(route('admin.blog.categories.destroy', $category))->assertSessionHasErrors('reassign_to');
    $this->delete(route('admin.blog.categories.destroy', $category), ['reassign_to' => $target->id])->assertRedirect();

    expect(BlogCategory::find($category->id))->toBeNull()
        ->and($article->fresh()->blog_category_id)->toBe($target->id);

    $author = $article->author;
    $otherAuthor = BlogAuthorProfile::factory()->create();
    $this->delete(route('admin.blog.authors.destroy', $author))->assertSessionHasErrors('reassign_to');
    $this->delete(route('admin.blog.authors.destroy', $author), ['reassign_to' => $otherAuthor->id])->assertRedirect();

    expect($article->fresh()->blog_author_profile_id)->toBe($otherAuthor->id);
});
