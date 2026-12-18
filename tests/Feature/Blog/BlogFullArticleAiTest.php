<?php

use App\Models\BlogArticle;
use App\Models\LaboratoryTest;
use App\Services\Blog\BlogContentValidator;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    $this->withoutMiddleware(RequirePassword::class);
});

function fakeFullArticleOpenAi(array $content, int $status = 200): void
{
    config(['services.openai.key' => 'test-openai-key', 'services.openai.model' => 'gpt-test']);

    Http::fake([
        'api.openai.com/*' => Http::response($status === 200 ? [
            'model' => 'gpt-test',
            'choices' => [['message' => ['content' => json_encode($content)]]],
        ] : ['error' => ['message' => 'boom']], $status),
    ]);
}

function sampleFullArticleAiResponse(): array
{
    return [
        'title' => '<b>Biometría hemática</b>: guía práctica para tu primer estudio',
        'excerpt' => 'Qué mide este estudio de sangre, cómo prepararte en casa y cuándo conviene consultarlo con tu médico.',
        'seo_title' => 'Biometría hemática: qué mide y cómo prepararte',
        'seo_description' => 'Conoce qué evalúa una biometría hemática, si requiere ayuno y cómo agendar tu estudio en Famedic.',
        'blocks' => [
            [
                'type' => 'paragraph',
                'level' => 2,
                'title' => '',
                'text' => 'Si tu médico te pidió una **biometría hemática** y es la primera vez que vas al laboratorio, es normal tener dudas sobre el ayuno o qué significan tantos números.',
                'cite' => '',
                'style' => '',
                'label' => '',
                'list_items' => [],
                'step_items' => [],
                'highlight_items' => [],
            ],
            [
                'type' => 'heading',
                'level' => 2,
                'title' => '',
                'text' => 'Qué revisa este estudio',
                'cite' => '',
                'style' => '',
                'label' => '',
                'list_items' => [],
                'step_items' => [],
                'highlight_items' => [],
            ],
            [
                'type' => 'list',
                'level' => 2,
                'title' => '',
                'text' => '',
                'cite' => '',
                'style' => 'unordered',
                'label' => '',
                'list_items' => ['Glóbulos rojos y hemoglobina', 'Glóbulos blancos (defensas)', 'Plaquetas'],
                'step_items' => [],
                'highlight_items' => [],
            ],
            [
                'type' => 'steps',
                'level' => 2,
                'title' => 'Cómo prepararte antes de tu cita',
                'text' => '',
                'cite' => '',
                'style' => '',
                'label' => '',
                'list_items' => [],
                'step_items' => [
                    ['title' => 'Revisa si te piden ayuno', 'text' => 'Confirma si tu orden incluye otros estudios como glucosa o perfil de lípidos.', 'icon' => 'clipboard'],
                    ['title' => 'Hidrátate con agua natural', 'text' => 'Tomar agua simple facilita la toma de muestra.', 'icon' => 'droplet'],
                    ['title' => 'Lleva tu orden médica', 'text' => 'Ten a la mano el nombre exacto del estudio al llegar a sucursal.', 'icon' => 'calendar'],
                ],
                'highlight_items' => [],
            ],
            [
                'type' => 'highlights',
                'level' => 2,
                'title' => 'Lo esencial en 30 segundos',
                'text' => '',
                'cite' => '',
                'style' => '',
                'label' => '',
                'list_items' => [],
                'step_items' => [],
                'highlight_items' => [
                    ['text' => 'La toma de muestra suele durar menos de 5 minutos.', 'icon' => 'flask'],
                    ['text' => 'No suspendas medicamentos sin indicación de tu médico.', 'icon' => 'stethoscope'],
                    ['text' => 'Interpreta los resultados siempre junto con tu historial clínico.', 'icon' => 'heart-pulse'],
                ],
            ],
            [
                'type' => 'quote',
                'level' => 2,
                'title' => '',
                'text' => 'Un resultado aislado no es un diagnóstico; su valor está en revisarlo con un médico que conozca tus síntomas.',
                'cite' => 'Equipo médico editorial de Famedic',
                'style' => '',
                'label' => '',
                'list_items' => [],
                'step_items' => [],
                'highlight_items' => [],
            ],
            [
                'type' => 'cta',
                'level' => 2,
                'title' => '',
                'text' => 'Agenda tu biometría hemática: consulta requisitos, sucursales y disponibilidad en línea con Famedic.',
                'cite' => '',
                'style' => '',
                'label' => 'Ver estudio en Famedic',
                'list_items' => [],
                'step_items' => [],
                'highlight_items' => [],
            ],
        ],
    ];
}

it('generates a complete structured article connected to a Famedic product and passes BlogContentValidator', function () {
    $writer = blogWriter();

    $test = LaboratoryTest::factory()->create([
        'name' => 'Biometría Hemática Completa',
    ]);

    fakeFullArticleOpenAi(sampleFullArticleAiResponse());

    $response = $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Biometría hemática: cómo prepararte',
        'category_name' => 'Estudios de laboratorio',
        'audience' => 'first_time',
        'tone' => 'warm_human',
        'length' => 'medium',
        'anti_ai_rules' => ['no_cliches', 'mexico_examples', 'direct_empathy', 'natural_rhythm', 'subtle_cta'],
        'include_blocks' => ['steps', 'highlights', 'quote', 'faq', 'cta', 'seo'],
        'editor_notes' => 'Resolver la duda de si se puede tomar agua natural antes de la toma.',
        'product' => [
            'label' => $test->name,
            'meta' => 'Chopo · Estudio de laboratorio',
            'target' => ['type' => 'laboratory_test', 'id' => $test->id],
        ],
    ])->assertOk();

    $suggestion = $response->json('suggestion');

    expect($suggestion['title'])->toBe('Biometría hemática: guía práctica para tu primer estudio')
        ->and($suggestion['excerpt'])->not->toBeEmpty()
        ->and($suggestion['seo_title'])->toBe('Biometría hemática: qué mide y cómo prepararte')
        ->and($suggestion['seo_description'])->not->toBeEmpty()
        ->and($suggestion['blocks'])->toHaveCount(7);

    $ctaBlock = collect($suggestion['blocks'])->firstWhere('type', 'cta');
    expect($ctaBlock)->not->toBeNull()
        ->and($ctaBlock['data']['target'])->toBe(['type' => 'laboratory_test', 'id' => $test->id])
        ->and($ctaBlock['data']['label'])->toBe('Ver estudio en Famedic');

    // Los bloques generados deben pasar validación estricta de publicación.
    $validated = app(BlogContentValidator::class)->normalize($suggestion['blocks'], $writer, null, true);
    expect($validated)->toHaveCount(7);

    Http::assertSent(function (Request $request) use ($test) {
        $messages = $request['messages'] ?? [];
        $userPrompt = $messages[1]['content'] ?? '';

        return str_contains($userPrompt, $test->name)
            && str_contains($userPrompt, 'Biometría hemática: cómo prepararte')
            && str_contains($userPrompt, 'Resolver la duda de si se puede tomar agua natural');
    });
});

it('appends a valid CTA block when requested even if OpenAI omits it, and respects excluding SEO', function () {
    $admin = blogAdmin();
    $raw = sampleFullArticleAiResponse();
    $raw['blocks'] = array_values(array_filter($raw['blocks'], fn ($b) => $b['type'] !== 'cta'));

    fakeFullArticleOpenAi($raw);

    $response = $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Chequeo preventivo anual',
        'audience' => 'general',
        'tone' => 'practical_steps',
        'length' => 'short',
        'include_blocks' => ['steps', 'cta'],
        'product' => [
            'label' => 'Membresía médica Famedic',
            'target' => ['type' => 'membership'],
        ],
    ])->assertOk();

    $suggestion = $response->json('suggestion');

    expect($suggestion['seo_title'])->toBe('')
        ->and($suggestion['seo_description'])->toBe('');

    $ctaBlock = collect($suggestion['blocks'])->firstWhere('type', 'cta');
    expect($ctaBlock)->not->toBeNull()
        ->and($ctaBlock['data']['target'])->toBe(['type' => 'membership']);

    app(BlogContentValidator::class)->normalize($suggestion['blocks'], $admin, null, true);
});

it('validates required and enum parameters on full-article generation', function () {
    blogAdmin();

    $this->postJson(route('admin.blog.ai.full-article'), [])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['topic']);

    $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'ab',
        'audience' => 'aliens',
        'tone' => 'robotic',
        'length' => 'epic',
        'anti_ai_rules' => ['invalid_rule'],
        'include_blocks' => ['invalid_block'],
    ])
        ->assertStatus(422)
        ->assertJsonValidationErrors(['topic', 'audience', 'tone', 'length', 'anti_ai_rules.0', 'include_blocks.0']);
});

it('enforces blog permissions on full-article generation', function () {
    blogAdministratorUser(['administrators.manage']);

    $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Prevención cardiovascular',
    ])->assertForbidden();

    // Un escritor no puede generar para el artículo de otro autor.
    $otherWriter = blogWriter(false);
    $otherArticle = BlogArticle::factory()->create([
        'blog_author_profile_id' => blogProfileFor($otherWriter)->id,
    ]);

    blogWriter();
    fakeFullArticleOpenAi(sampleFullArticleAiResponse());

    $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Prevención cardiovascular',
        'article_id' => $otherArticle->id,
    ])->assertForbidden();

    // Un administrador del blog sí puede generar para cualquier artículo.
    blogAdmin();
    $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Prevención cardiovascular',
        'article_id' => $otherArticle->id,
    ])->assertOk();
});

it('handles missing OpenAI configuration and upstream errors cleanly', function () {
    blogAdmin();

    config(['services.openai.key' => null]);
    Http::fake();

    $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Cómo leer tu química sanguínea',
    ])
        ->assertStatus(503)
        ->assertJsonPath('message', 'La IA no está configurada: falta OPENAI_API_KEY en el servidor.');

    Http::assertNothingSent();

    fakeFullArticleOpenAi([], 500);
    $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Cómo leer tu química sanguínea',
    ])
        ->assertStatus(502)
        ->assertJsonPath('message', 'No se pudo generar la sugerencia con IA. Intenta de nuevo.');

});

it('returns 503 with a clear Spanish message when OpenAI rate limits requests', function () {
    blogAdmin();

    fakeFullArticleOpenAi([], 429);
    $this->postJson(route('admin.blog.ai.full-article'), [
        'topic' => 'Cómo leer tu química sanguínea',
    ])
        ->assertStatus(503)
        ->assertJsonPath('message', 'OpenAI está saturado o se alcanzó el límite de uso. Intenta de nuevo en unos minutos.');
});
