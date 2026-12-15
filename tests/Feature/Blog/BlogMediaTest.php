<?php

use App\Models\BlogArticle;
use App\Models\BlogCategory;
use App\Models\BlogMedia;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
});

it('issues a limited-scope signature without exposing the secret', function () {
    blogFakeCloudinary();
    $writer = blogWriter();

    $response = $this->postJson(route('admin.blog.media.sign'), [
        'kind' => 'image', 'filename' => 'portada.jpg', 'bytes' => 300000, 'mime' => 'image/jpeg',
    ])->assertCreated();

    $fields = $response->json('upload.fields');
    $media = BlogMedia::findOrFail($response->json('media.id'));

    expect($response->getContent())->not->toContain('test-secret')
        ->and($response->json('upload.upload_url'))->toBe('https://api.cloudinary.test/v1_1/test-cloud/image/upload')
        ->and($fields['type'])->toBe('authenticated')
        ->and($fields['overwrite'])->toBe('false')
        ->and($fields['public_id'])->toStartWith('famedic/blog/')
        ->and($fields['public_id'])->toBe($media->public_id)
        ->and($fields['api_key'])->toBe('test-key')
        ->and($media->status)->toBe(BlogMedia::STATUS_PENDING)
        ->and($media->uploaded_by_administrator_id)->toBe($writer->administrator->id);

    $params = collect($fields)->except(['api_key', 'signature'])->sortKeys()->map(fn ($v, $k) => "{$k}={$v}")->implode('&');
    expect($fields['signature'])->toBe(sha1($params.'test-secret'));
});

it('rejects unsupported files, oversize files, unauthorized users and missing configuration', function () {
    blogFakeCloudinary();
    blogWriter();

    $this->postJson(route('admin.blog.media.sign'), ['kind' => 'image', 'filename' => 'malware.exe', 'bytes' => 100])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson(route('admin.blog.media.sign'), ['kind' => 'image', 'filename' => 'foto.svg', 'bytes' => 100, 'mime' => 'image/svg+xml'])->assertUnprocessable();
    $this->postJson(route('admin.blog.media.sign'), ['kind' => 'image', 'filename' => 'enorme.jpg', 'bytes' => 50 * 1024 * 1024])->assertUnprocessable()->assertJsonValidationErrors('file');
    $this->postJson(route('admin.blog.media.sign'), ['kind' => 'pdf', 'filename' => 'a.pdf', 'bytes' => 100])->assertUnprocessable();

    config(['blog.cloudinary.api_secret' => null]);
    $this->postJson(route('admin.blog.media.sign'), ['kind' => 'image', 'filename' => 'a.jpg', 'bytes' => 100])->assertUnprocessable()->assertJsonValidationErrors('file');

    blogAdministratorUser(['administrators.manage']);
    $this->postJson(route('admin.blog.media.sign'), ['kind' => 'image', 'filename' => 'a.jpg', 'bytes' => 100])->assertForbidden();

    expect(BlogMedia::count())->toBe(0);
});

it('confirms an upload only with a valid provider signature and authoritative metadata', function () {
    blogFakeCloudinary();
    blogWriter();

    $ticket = $this->postJson(route('admin.blog.media.sign'), ['kind' => 'image', 'filename' => 'a.jpg', 'bytes' => 1000, 'mime' => 'image/jpeg'])->json();
    $publicId = $ticket['upload']['fields']['public_id'];
    $mediaId = $ticket['media']['id'];

    $this->postJson(route('admin.blog.media.confirm', $mediaId), [
        'public_id' => $publicId, 'version' => 1733600000, 'signature' => 'forged',
    ])->assertUnprocessable();
    expect(BlogMedia::find($mediaId)->status)->toBe(BlogMedia::STATUS_PENDING);

    $this->postJson(route('admin.blog.media.confirm', $mediaId), [
        'public_id' => $publicId, 'version' => 1733600000, 'signature' => sha1("public_id={$publicId}&version=1733600000test-secret"),
    ])->assertOk()->assertJsonPath('media.id', $mediaId)->assertJsonPath('media.format', 'jpg');

    $media = BlogMedia::find($mediaId);
    expect($media->status)->toBe(BlogMedia::STATUS_READY)
        ->and($media->bytes)->toBe(204800)
        ->and($media->unreferenced_since)->not->toBeNull();

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/resources/image/authenticated/'));
});

it('discards uploads whose real format does not match the allowed list', function () {
    blogFakeCloudinary(['format' => 'pdf']);
    blogWriter();

    $ticket = $this->postJson(route('admin.blog.media.sign'), ['kind' => 'image', 'filename' => 'a.jpg', 'bytes' => 1000])->json();
    $publicId = $ticket['upload']['fields']['public_id'];

    $this->postJson(route('admin.blog.media.confirm', $ticket['media']['id']), [
        'public_id' => $publicId, 'version' => 1, 'signature' => sha1("public_id={$publicId}&version=1test-secret"),
    ])->assertUnprocessable();

    expect(BlogMedia::find($ticket['media']['id']))->toBeNull();
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/image/destroy'));
});

it('does not let a writer confirm or reference media uploaded by someone else', function () {
    blogFakeCloudinary();
    $owner = blogWriter(false);
    $foreign = blogReadyMedia($owner);
    $pending = blogReadyMedia($owner, 'image', ['status' => BlogMedia::STATUS_PENDING]);

    blogWriter();
    $this->postJson(route('admin.blog.media.confirm', $pending), ['public_id' => $pending->public_id, 'version' => 1, 'signature' => 'x'])->assertForbidden();

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blocks' => [
        ['id' => 'i', 'type' => 'image', 'data' => ['media_id' => $foreign->id, 'alt' => 'Foto', 'caption' => '']],
    ]]))->assertSessionHasErrors('blocks.0.media_id');

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['cover_media_id' => $foreign->id, 'cover_alt' => 'x']))
        ->assertSessionHasErrors('cover_media_id');

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blocks' => [
        ['id' => 'v', 'type' => 'video', 'data' => ['media_id' => 999999]],
    ]]))->assertSessionHasErrors('blocks.0.media_id');

    expect(BlogArticle::count())->toBe(0);
});

it('rejects media of the wrong kind or not yet confirmed', function () {
    blogFakeCloudinary();
    $writer = blogWriter();
    $audio = blogReadyMedia($writer, 'audio');
    $pending = blogReadyMedia($writer, 'image', ['status' => BlogMedia::STATUS_PENDING]);

    $this->post(route('admin.blog.articles.store'), blogArticlePayload(['blocks' => [
        ['id' => 'i', 'type' => 'image', 'data' => ['media_id' => $audio->id, 'alt' => 'x']],
        ['id' => 'j', 'type' => 'image', 'data' => ['media_id' => $pending->id, 'alt' => 'x']],
    ]]))->assertSessionHasErrors(['blocks.0.media_id', 'blocks.1.media_id']);
});

it('keeps draft media private and switches visibility with the article', function () {
    blogFakeCloudinary();
    $writer = blogWriter();
    $category = BlogCategory::factory()->create();
    $image = blogReadyMedia($writer);
    $cover = blogReadyMedia($writer);

    $payload = blogArticlePayload([
        'slug' => 'nota-con-medios',
        'blog_category_id' => $category->id,
        'cover_media_id' => $cover->id,
        'cover_alt' => 'Portada',
        'blocks' => [
            ['id' => 'p', 'type' => 'paragraph', 'data' => ['text' => 'Texto']],
            ['id' => 'i', 'type' => 'image', 'data' => ['media_id' => $image->id, 'alt' => 'Muestra de sangre', 'caption' => 'Pie']],
        ],
    ]);

    $this->post(route('admin.blog.articles.store'), $payload)->assertSessionHasNoErrors();
    $article = BlogArticle::latest('id')->first();

    // Borrador: privado y referenciado, sin llamadas de cambio de visibilidad.
    expect($image->fresh())->delivery_type->toBe(BlogMedia::DELIVERY_AUTHENTICATED)->unreferenced_since->toBeNull();
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/rename'));

    // La vista previa usa URL firmada de entrega autenticada.
    $this->get(route('admin.blog.articles.preview', $article))
        ->assertInertia(fn (Assert $page) => $page->where('article.blocks.1.media.url', fn ($url) => str_contains($url, '/image/authenticated/s--') && str_contains($url, $image->public_id)));

    // Un visitante no ve nada del borrador (ni medios).
    auth()->logout();
    $this->get('/educacion-en-salud/nota-con-medios')->assertNotFound()->assertDontSee($image->public_id, false);

    // Publicar: los medios pasan a entrega pública.
    $this->actingAs($writer);
    $this->put(route('admin.blog.articles.update', $article), [...$payload, 'action' => 'publish'])->assertSessionHasNoErrors();

    expect($image->fresh()->delivery_type)->toBe(BlogMedia::DELIVERY_PUBLIC)
        ->and($cover->fresh()->delivery_type)->toBe(BlogMedia::DELIVERY_PUBLIC);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/image/rename')
        && $request['from_public_id'] === $image->public_id && $request['to_type'] === 'upload');

    auth()->logout();
    $this->get('/educacion-en-salud/nota-con-medios')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('article.blocks.1.media.url', fn ($url) => str_contains($url, '/image/upload/') && ! str_contains($url, 's--'))
            ->where('article.cover.alt', 'Portada'));

    // Retirar: vuelven a privado.
    $this->actingAs($writer);
    $this->post(route('admin.blog.articles.unpublish', $article));
    expect($image->fresh()->delivery_type)->toBe(BlogMedia::DELIVERY_AUTHENTICATED);
    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/image/rename') && $request['to_type'] === 'authenticated');
});

it('never prunes referenced media and removes stale unreferenced uploads', function () {
    blogFakeCloudinary();
    $writer = blogWriter(false);
    $used = blogReadyMedia($writer, 'image', ['unreferenced_since' => now()->subDays(30)]);
    $stale = blogReadyMedia($writer, 'image', ['unreferenced_since' => now()->subDays(30)]);
    $recent = blogReadyMedia($writer, 'image', ['unreferenced_since' => now()->subDay()]);
    $abandoned = blogReadyMedia($writer, 'image', ['status' => BlogMedia::STATUS_PENDING, 'unreferenced_since' => null]);
    $abandoned->forceFill(['created_at' => now()->subDays(2)])->save();

    $article = BlogArticle::factory()->create();
    $article->media()->attach($used->id);

    $this->artisan('blog:prune-media')->assertSuccessful();

    expect(BlogMedia::find($used->id))->not->toBeNull()
        ->and(BlogMedia::find($used->id)->unreferenced_since)->toBeNull()
        ->and(BlogMedia::find($stale->id))->toBeNull()
        ->and(BlogMedia::find($recent->id))->not->toBeNull()
        ->and(BlogMedia::find($abandoned->id))->toBeNull();

    Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/image/destroy') && $request['public_id'] === $stale->public_id);
    Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/image/destroy') && $request['public_id'] === $used->public_id);
});

it('prevents deleting media rows that are still referenced at the database level', function () {
    $writer = blogWriter(false);
    $media = blogReadyMedia($writer);
    BlogArticle::factory()->create()->media()->attach($media->id);

    expect(fn () => $media->delete())->toThrow(\Illuminate\Database\QueryException::class);
});
