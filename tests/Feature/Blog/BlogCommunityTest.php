<?php

use App\Models\BlogArticle;
use App\Models\BlogArticleReaction;
use App\Models\BlogComment;
use App\Models\BlogCommunitySetting;
use App\Models\User;
use App\Services\Blog\BlogCommunityService;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

it('permite a un visitante hacer toggle de reacciones con cookie visitor_token y a un usuario logueado por user_id', function () {
    $article = blogPublishedArticle();

    // Visitante agrega reacción "useful": recibe cookie famedic_blog_visitor.
    $first = $this->postJson(route('blog.articles.reactions.toggle', $article->slug), [
        'reaction_type' => BlogArticleReaction::TYPE_USEFUL,
    ]);

    $first->assertOk()
        ->assertJson([
            'active' => true,
            'counts' => [
                'useful' => 1,
                'helpful' => 0,
                'insightful' => 0,
                'interested' => 0,
            ],
            'viewer_reactions' => ['useful'],
        ])
        ->assertCookie(BlogCommunityService::VISITOR_COOKIE);

    $visitorToken = BlogArticleReaction::query()->where('blog_article_id', $article->id)->value('visitor_token');
    expect($visitorToken)->not->toBeEmpty();

    // Mismo visitante repite clic con su cookie -> elimina su reacción (toggle off).
    $second = $this->withCredentials()->withCookie(BlogCommunityService::VISITOR_COOKIE, $visitorToken)
        ->postJson(route('blog.articles.reactions.toggle', $article->slug), [
            'reaction_type' => BlogArticleReaction::TYPE_USEFUL,
        ]);

    $second->assertOk()
        ->assertJson([
            'active' => false,
            'counts' => ['useful' => 0],
            'viewer_reactions' => [],
        ]);

    // Usuario logueado reacciona por user_id.
    $user = User::factory()->create();
    $this->actingAs($user)
        ->postJson(route('blog.articles.reactions.toggle', $article->slug), [
            'reaction_type' => BlogArticleReaction::TYPE_HELPFUL,
        ])
        ->assertOk()
        ->assertJson([
            'active' => true,
            'counts' => ['helpful' => 1],
            'viewer_reactions' => ['helpful'],
        ]);

    expect(BlogArticleReaction::query()->where('blog_article_id', $article->id)->where('user_id', $user->id)->count())->toBe(1);

    // Segundo clic del usuario logueado quita la reacción.
    $this->actingAs($user)
        ->postJson(route('blog.articles.reactions.toggle', $article->slug), [
            'reaction_type' => BlogArticleReaction::TYPE_HELPFUL,
        ])
        ->assertOk()
        ->assertJson([
            'active' => false,
            'counts' => ['helpful' => 0],
            'viewer_reactions' => [],
        ]);
});

it('bloquea reacciones cuando están desactivadas globalmente o por override del artículo', function () {
    $article = blogPublishedArticle();

    BlogCommunitySetting::create([
        'reactions_enabled' => false,
    ]);

    $this->postJson(route('blog.articles.reactions.toggle', $article->slug), [
        'reaction_type' => BlogArticleReaction::TYPE_USEFUL,
    ])->assertForbidden();

    // Override del artículo habilitando reacciones prevalece sobre el global apagado.
    $article->update(['reactions_mode' => BlogArticle::REACTIONS_MODE_ENABLED]);

    $this->postJson(route('blog.articles.reactions.toggle', $article->slug), [
        'reaction_type' => BlogArticleReaction::TYPE_USEFUL,
    ])->assertOk()->assertJson(['active' => true]);

    // Con global encendido pero artículo en disabled -> bloquea (403).
    BlogCommunitySetting::query()->first()->update(['reactions_enabled' => true]);
    $article->update(['reactions_mode' => BlogArticle::REACTIONS_MODE_DISABLED]);

    $this->postJson(route('blog.articles.reactions.toggle', $article->slug), [
        'reaction_type' => BlogArticleReaction::TYPE_INSIGHTFUL,
    ])->assertForbidden();
});

it('crea comentarios pendientes con moderación activa y los muestra solo al aprobarse sin exponer datos privados', function () {
    $article = blogPublishedArticle();

    // Moderación activa por defecto.
    $response = $this->postJson(route('blog.articles.comments.store', $article->slug), [
        'author_name' => 'Laura Méndez',
        'author_email' => 'laura@example.com',
        'body' => 'Excelente explicación sobre los estudios de laboratorio.',
    ]);

    $response->assertCreated()
        ->assertJson([
            'status' => BlogComment::STATUS_PENDING,
            'comment' => null,
        ]);

    $comment = BlogComment::query()->where('blog_article_id', $article->id)->firstOrFail();
    expect($comment->status)->toBe(BlogComment::STATUS_PENDING)
        ->and($comment->author_email)->toBe('laura@example.com')
        ->and($comment->ip_hash)->not->toBeNull();

    // No aparece en público mientras está pendiente.
    $this->get(route('blog.show', $article->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Blog/Show')
            ->where('community.comments.count', 0)
            ->has('community.comments.items', 0));

    // Al aprobarse aparece en público sin author_email ni ip_hash.
    $comment->update(['status' => BlogComment::STATUS_APPROVED]);

    $this->get(route('blog.show', $article->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Blog/Show')
            ->where('community.comments.count', 1)
            ->has('community.comments.items', 1, fn (Assert $item) => $item
                ->where('author_name', 'Laura Méndez')
                ->where('is_verified_user', false)
                ->where('body', 'Excelente explicación sobre los estudios de laboratorio.')
                ->missing('author_email')
                ->missing('ip_hash')
                ->etc()));
});

it('publica comentarios de usuarios logueados al instante cuando la moderación previa está desactivada', function () {
    $article = blogPublishedArticle();
    BlogCommunitySetting::create([
        'comments_require_moderation' => false,
    ]);

    $user = User::factory()->create([
        'name' => 'Carlos',
        'email' => 'carlos.reader@example.com',
    ]);

    $response = $this->actingAs($user)->postJson(route('blog.articles.comments.store', $article->slug), [
        'body' => 'Me ayudó mucho para preparar mi cita.',
    ]);

    $response->assertCreated()
        ->assertJson([
            'status' => BlogComment::STATUS_APPROVED,
            'comment' => [
                'is_verified_user' => true,
                'body' => 'Me ayudó mucho para preparar mi cita.',
            ],
        ]);

    expect(BlogComment::query()->where('user_id', $user->id)->where('status', BlogComment::STATUS_APPROVED)->count())->toBe(1);
});

it('respeta solo logueados, comentarios cerrados, comentarios ocultos y overrides por artículo', function () {
    $article = blogPublishedArticle();

    BlogComment::create([
        'blog_article_id' => $article->id,
        'author_name' => 'Ana Pérez',
        'body' => 'Comentario ya aprobado.',
        'status' => BlogComment::STATUS_APPROVED,
    ]);

    // 1. Solo logueados bloquea visitantes (403) pero permite a usuarios con sesión.
    $setting = BlogCommunitySetting::create([
        'comments_enabled' => true,
        'comments_visible' => true,
        'comments_allow_visitors' => false,
        'comments_require_moderation' => false,
    ]);

    $this->postJson(route('blog.articles.comments.store', $article->slug), [
        'author_name' => 'Visitante',
        'body' => 'Intento sin sesión',
    ])->assertForbidden();

    $user = User::factory()->create();
    $this->actingAs($user)->postJson(route('blog.articles.comments.store', $article->slug), [
        'body' => 'Comentario autenticado válido.',
    ])->assertCreated();

    // 2. Comentarios desactivados globalmente: bloquea nuevos pero sigue mostrando aprobados.
    $setting->update(['comments_enabled' => false, 'comments_allow_visitors' => true]);

    $this->get(route('blog.show', $article->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('community.comments.visible', true)
            ->where('community.comments.open', false)
            ->where('community.comments.count', 2));

    $this->actingAs($user)->postJson(route('blog.articles.comments.store', $article->slug), [
        'body' => 'No debería poder enviar',
    ])->assertForbidden();

    // 3. Comentarios ocultos globalmente: no muestra ni acepta comentarios.
    $setting->update(['comments_visible' => false]);

    $this->get(route('blog.show', $article->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('community.comments.visible', false)
            ->where('community.comments.open', false)
            ->where('community.comments.count', 0));

    // 4. Override por artículo en "enabled" prevalece sobre global oculto.
    $article->update(['comments_mode' => BlogArticle::COMMENTS_MODE_ENABLED]);

    $this->get(route('blog.show', $article->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('community.comments.visible', true)
            ->where('community.comments.open', true)
            ->where('community.comments.count', 2));

    // 5. Override por artículo en "hidden" oculta aunque global esté encendido.
    $setting->update(['comments_visible' => true, 'comments_enabled' => true]);
    $article->update(['comments_mode' => BlogArticle::COMMENTS_MODE_HIDDEN]);

    $this->get(route('blog.show', $article->slug))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('community.comments.visible', false)
            ->where('community.comments.open', false)
            ->where('community.comments.count', 0));

    $this->actingAs($user)->postJson(route('blog.articles.comments.store', $article->slug), [
        'body' => 'Bloqueado por override hidden',
    ])->assertForbidden();
});

it('ignora silenciosamente envíos con honeypot en comentarios', function () {
    $article = blogPublishedArticle();

    $this->postJson(route('blog.articles.comments.store', $article->slug), [
        'author_name' => 'Bot',
        'body' => 'Compra ahora en mi sitio',
        'website' => 'https://spam.example.test',
    ])->assertCreated();

    expect(BlogComment::query()->count())->toBe(0);
});

it('restringe el panel de comentarios a administradores del blog y permite configurar, moderar y eliminar', function () {
    $article = blogPublishedArticle();

    $comment = BlogComment::create([
        'blog_article_id' => $article->id,
        'author_name' => 'Lectura de prueba',
        'author_email' => 'lector@example.com',
        'body' => '¿Puedo acudir sin cita previa?',
        'status' => BlogComment::STATUS_PENDING,
    ]);

    // Escritor sin blog.manage.all recibe 403.
    blogWriter();
    $this->get(route('admin.blog.comments.index'))->assertForbidden();
    $this->put(route('admin.blog.comments.settings.update'), [
        'comments_enabled' => false,
        'comments_visible' => true,
        'comments_allow_visitors' => true,
        'comments_require_moderation' => true,
        'reactions_enabled' => true,
    ])->assertForbidden();
    $this->patch(route('admin.blog.comments.update', $comment), ['status' => BlogComment::STATUS_APPROVED])->assertForbidden();
    $this->delete(route('admin.blog.comments.destroy', $comment))->assertForbidden();

    // Admin del blog puede ver el panel, actualizar configuración, moderar y eliminar.
    $admin = blogAdmin();

    $this->get(route('admin.blog.comments.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Blog/Comments/Index')
            ->where('counts.pending', 1)
            ->where('blogPendingCommentsCount', 1)
            ->has('comments.data', 1));

    $this->put(route('admin.blog.comments.settings.update'), [
        'comments_enabled' => true,
        'comments_visible' => true,
        'comments_allow_visitors' => false,
        'comments_require_moderation' => false,
        'reactions_enabled' => false,
    ])->assertRedirect();

    $savedSettings = BlogCommunitySetting::current();
    expect($savedSettings->comments_allow_visitors)->toBeFalse()
        ->and($savedSettings->comments_require_moderation)->toBeFalse()
        ->and($savedSettings->reactions_enabled)->toBeFalse();

    // Aprobar -> Ocultar -> Spam -> Eliminar
    $this->patch(route('admin.blog.comments.update', $comment), [
        'status' => BlogComment::STATUS_APPROVED,
    ])->assertRedirect();

    $comment->refresh();
    expect($comment->status)->toBe(BlogComment::STATUS_APPROVED)
        ->and($comment->moderated_by)->toBe($admin->id)
        ->and($comment->moderated_at)->not->toBeNull();

    $this->patch(route('admin.blog.comments.update', $comment), [
        'status' => BlogComment::STATUS_HIDDEN,
    ])->assertRedirect();
    expect($comment->fresh()->status)->toBe(BlogComment::STATUS_HIDDEN);

    $this->patch(route('admin.blog.comments.update', $comment), [
        'status' => BlogComment::STATUS_SPAM,
    ])->assertRedirect();
    expect($comment->fresh()->status)->toBe(BlogComment::STATUS_SPAM);

    $this->delete(route('admin.blog.comments.destroy', $comment))->assertRedirect();
    expect(BlogComment::query()->find($comment->id))->toBeNull();

    // Override por artículo se guarda desde el editor de artículos.
    $this->put(route('admin.blog.articles.update', $article), blogArticlePayload([
        'title' => $article->title,
        'slug' => $article->slug,
        'excerpt' => $article->excerpt,
        'cover_media_id' => $article->cover_media_id,
        'cover_alt' => $article->cover_alt ?: 'Portada',
        'blog_category_id' => $article->blog_category_id,
        'comments_mode' => BlogArticle::COMMENTS_MODE_DISABLED,
        'reactions_mode' => BlogArticle::REACTIONS_MODE_DISABLED,
    ]))->assertRedirect();

    $article->refresh();
    expect($article->comments_mode)->toBe(BlogArticle::COMMENTS_MODE_DISABLED)
        ->and($article->reactions_mode)->toBe(BlogArticle::REACTIONS_MODE_DISABLED);
});
