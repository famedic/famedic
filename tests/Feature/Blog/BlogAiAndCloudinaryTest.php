<?php

use App\Models\BlogMedia;
use App\Services\Blog\BlogMediaService;
use App\Support\Blog\CloudinaryEnv;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
});

function fakeOpenAi(array $content, int $status = 200): void
{
    config(['services.openai.key' => 'test-openai-key', 'services.openai.model' => 'gpt-test']);

    Http::fake([
        'api.openai.com/*' => Http::response($status === 200 ? [
            'model' => 'gpt-test',
            'choices' => [['message' => ['content' => json_encode($content)]]],
        ] : ['error' => ['message' => 'boom']], $status),
    ]);
}

it('resolves cloudinary credentials from standard names, aliases and CLOUDINARY_URL', function () {
    $standard = CloudinaryEnv::resolve(fn ($k) => ['CLOUDINARY_CLOUD_NAME' => 'std-cloud', 'CLOUDINARY_API_KEY' => 'k1', 'CLOUDINARY_API_SECRET' => 's1'][$k] ?? null);
    expect($standard)->toBe(['cloud_name' => 'std-cloud', 'api_key' => 'k1', 'api_secret' => 's1']);

    $alias = CloudinaryEnv::resolve(fn ($k) => ['CLOUDINARY_PROJECT' => ' proj ', 'CLOUDINARY_KEY' => 'k2', 'CLOUDINARY_SECRET' => '"s2"'][$k] ?? null);
    expect($alias)->toBe(['cloud_name' => 'proj', 'api_key' => 'k2', 'api_secret' => 's2']);

    $url = CloudinaryEnv::resolve(fn ($k) => ['CLOUDINARY_URL' => 'cloudinary://ukey:usecret@ucloud'][$k] ?? null);
    expect($url)->toBe(['cloud_name' => 'ucloud', 'api_key' => 'ukey', 'api_secret' => 'usecret']);

    $priority = CloudinaryEnv::resolve(fn ($k) => ['CLOUDINARY_CLOUD_NAME' => 'std', 'CLOUDINARY_PROJECT' => 'alias'][$k] ?? null);
    expect($priority['cloud_name'])->toBe('std');

    $empty = CloudinaryEnv::resolve(fn ($k) => null);
    expect($empty)->toBe(['cloud_name' => null, 'api_key' => null, 'api_secret' => null]);
});

it('reports cloudinary mode to the blog editors when configured', function () {
    blogFakeCloudinary();
    blogAdmin();

    $this->get(route('admin.blog.authors.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('mediaConfig.mode', 'cloudinary')->where('mediaConfig.enabled', true)->has('aiAvailable'));
});

it('builds optimized cloudinary delivery urls including face-cropped avatars', function () {
    blogFakeCloudinary();
    $admin = blogAdmin();
    $media = blogReadyMedia($admin);
    $media->forceFill(['delivery_type' => BlogMedia::DELIVERY_PUBLIC])->save();

    $service = app(BlogMediaService::class);
    $avatar = $service->url($media->fresh(), 'avatar');
    $content = $service->url($media->fresh(), 'content');

    expect($avatar)->toContain('/image/upload/c_fill,g_face,w_256,h_256/f_auto,q_auto/')
        ->and($avatar)->toStartWith('https://res.cloudinary.test/test-cloud/')
        ->and($content)->toContain('c_limit,w_1600/f_auto,q_auto');
});

it('lists recent blog images in the library respecting ownership', function () {
    blogFakeCloudinary();
    $writer = blogWriter();
    $mine = blogReadyMedia($writer);
    $other = blogReadyMedia(blogAdmin(false));

    $ids = collect($this->getJson(route('admin.blog.media.library'))->assertOk()->json('media'))->pluck('id');
    expect($ids)->toContain($mine->id)->not->toContain($other->id);

    blogAdmin();
    $ids = collect($this->getJson(route('admin.blog.media.library'))->assertOk()->json('media'))->pluck('id');
    expect($ids)->toContain($mine->id)->toContain($other->id);
});

it('generates an author biography with openai', function () {
    fakeOpenAi(['bio' => '  <b>Dra. Ana Ruiz</b> es médica con enfoque preventivo. ']);
    $writer = blogWriter();
    $profile = blogProfileFor($writer);

    $this->postJson(route('admin.blog.ai.author-bio'), [
        'mode' => 'generate',
        'tone' => 'cercano',
        'length' => 'breve',
        'display_name' => 'Dra. Ana Ruiz',
        'headline' => 'Medicina general',
        'author_id' => $profile->id,
    ])->assertOk()->assertJsonPath('suggestion.bio', 'Dra. Ana Ruiz es médica con enfoque preventivo.');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), 'api.openai.com')
        && str_contains($request['messages'][1]['content'], 'Dra. Ana Ruiz')
        && $request['response_format']['type'] === 'json_schema');
});

it('protects the biography endpoint and validates input', function () {
    fakeOpenAi(['bio' => 'x']);

    $this->postJson(route('admin.blog.ai.author-bio'), ['display_name' => 'Ana'])->assertUnauthorized();

    blogAdministratorUser(['administrators.manage']);
    $this->postJson(route('admin.blog.ai.author-bio'), ['display_name' => 'Ana'])->assertForbidden();

    $writer = blogWriter();
    $other = blogProfileFor(blogWriter(false));
    $this->actingAs($writer)->postJson(route('admin.blog.ai.author-bio'), ['display_name' => 'Ana', 'author_id' => $other->id])->assertForbidden();

    blogAdmin();
    $this->postJson(route('admin.blog.ai.author-bio'), ['mode' => 'improve', 'display_name' => 'Ana'])->assertUnprocessable();
    $this->postJson(route('admin.blog.ai.author-bio'), ['tone' => 'agresivo', 'display_name' => 'Ana'])->assertUnprocessable();
    $this->postJson(route('admin.blog.ai.author-bio'), [])->assertUnprocessable();
});

it('returns spanish errors when openai fails or is not configured', function () {
    blogAdmin();

    config(['services.openai.key' => null]);
    Http::fake();
    $this->postJson(route('admin.blog.ai.author-bio'), ['display_name' => 'Ana'])
        ->assertStatus(503)
        ->assertJsonPath('message', 'La IA no está configurada: falta OPENAI_API_KEY en el servidor.');
    Http::assertNothingSent();

    fakeOpenAi([], 500);
    $this->postJson(route('admin.blog.ai.article'), ['task' => 'excerpt', 'title' => 'Chequeos anuales'])
        ->assertStatus(502)
        ->assertJsonPath('message', 'No se pudo generar la sugerencia con IA. Intenta de nuevo.');
});

it('helps with article excerpt, seo, polishing and outline', function () {
    fakeOpenAi([
        'excerpt' => str_repeat('Resumen útil. ', 40),
        'seo_title' => 'Chequeos anuales: guía práctica',
        'seo_description' => 'Qué incluye un chequeo anual y cómo prepararte.',
        'text' => 'Un chequeo anual ayuda a conocer tu estado de salud.',
        'outline' => ['¿Qué es un chequeo?', '<i>Cómo prepararte</i>', ''],
    ]);
    blogWriter();

    $excerpt = $this->postJson(route('admin.blog.ai.article'), ['task' => 'excerpt', 'title' => 'Chequeos anuales', 'category' => 'Chequeos médicos'])
        ->assertOk()->json('suggestion.excerpt');
    expect(mb_strlen($excerpt))->toBeLessThanOrEqual(300);

    $this->postJson(route('admin.blog.ai.article'), ['task' => 'seo', 'title' => 'Chequeos anuales'])
        ->assertOk()
        ->assertJsonPath('suggestion.seo_title', 'Chequeos anuales: guía práctica');

    $this->postJson(route('admin.blog.ai.article'), ['task' => 'outline', 'title' => 'Chequeos anuales'])
        ->assertOk()
        ->assertJsonPath('suggestion.outline', ['¿Qué es un chequeo?', 'Cómo prepararte']);

    $this->postJson(route('admin.blog.ai.article'), ['task' => 'polish', 'text' => 'chequeo anual ayuda conocer salud'])
        ->assertOk()
        ->assertJsonPath('suggestion.text', 'Un chequeo anual ayuda a conocer tu estado de salud.');

    $this->postJson(route('admin.blog.ai.article'), ['task' => 'invent', 'title' => 'x'])->assertUnprocessable();
    $this->postJson(route('admin.blog.ai.article'), ['task' => 'excerpt'])->assertUnprocessable();

    auth()->logout();
    $this->postJson(route('admin.blog.ai.article'), ['task' => 'excerpt', 'title' => 'x'])->assertUnauthorized();
});
