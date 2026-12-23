<?php

use App\Models\BlogArticle;
use App\Models\BlogMedia;
use App\Services\Blog\BlogContentRenderer;
use App\Services\Blog\BlogContentValidator;
use App\Services\Blog\BlogCtaDestinations;
use Database\Seeders\HealthEducationSeeder;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

require_once __DIR__.'/helpers.php';

beforeEach(function () {
    Storage::fake('public');
    config()->set('blog.cloudinary.cloud_name', null);
    config()->set('blog.cloudinary.api_key', null);
    config()->set('blog.cloudinary.api_secret', null);
});

/** Palabras del contenido, con el mismo criterio que el tiempo de lectura del blog. */
function seededArticleWords(BlogArticle $article): int
{
    $text = app(BlogContentRenderer::class)->plainText($article->blocks());

    return count(preg_split('/[^\p{L}\p{N}]+/u', $text, -1, PREG_SPLIT_NO_EMPTY));
}

it('seeds the 7 health education articles idempotently', function () {
    $this->seed(HealthEducationSeeder::class);
    $first = BlogArticle::query()->orderBy('slug')->get()
        ->map(fn (BlogArticle $a) => [$a->slug, $a->content, $a->seo_title, $a->seo_description, $a->cover_media_id])
        ->all();

    $this->seed(HealthEducationSeeder::class);

    $second = BlogArticle::query()->orderBy('slug')->get()
        ->map(fn (BlogArticle $a) => [$a->slug, $a->content, $a->seo_title, $a->seo_description, $a->cover_media_id])
        ->all();

    expect(BlogArticle::query()->count())->toBe(7)
        ->and($second)->toBe($first)
        ->and(BlogMedia::query()->count())->toBe(BlogMedia::query()->distinct()->count('public_id'));
});

it('seeds complete articles with valid enriched blocks, own seo and recent dates', function () {
    $this->seed(HealthEducationSeeder::class);

    $admin = blogAdmin(actingAs: false);
    $validator = app(BlogContentValidator::class);
    $destinations = app(BlogCtaDestinations::class);

    $expected = [
        '5-habitos-para-una-vida-mas-saludable' => 1,
        'como-reducir-el-estres-en-tu-dia-a-dia' => 5,
        'alimentacion-saludable-claves-para-tu-bienestar' => 9,
        'la-importancia-de-los-chequeos-medicos' => 14,
        'como-mantener-una-presion-arterial-saludable' => 20,
        'como-prepararte-para-tus-estudios-de-laboratorio' => 27,
        'cuidados-esenciales-para-la-salud-de-tus-hijos' => 35,
    ];

    expect(BlogArticle::query()->count())->toBe(count($expected));

    foreach ($expected as $slug => $daysAgo) {
        $article = BlogArticle::query()->where('slug', $slug)->firstOrFail();
        $blocks = $article->blocks();
        $types = collect($blocks)->pluck('type')->unique()->values()->all();

        // BlogContentValidator acepta el contenido tal cual quedó guardado (modo publicación).
        $normalized = $validator->normalize($blocks, $admin, $article, true);
        expect($normalized)->toHaveCount(count($blocks), $slug);

        expect(count($blocks))->toBeGreaterThanOrEqual(9, $slug)
            ->and(count($blocks))->toBeLessThanOrEqual(10, $slug)
            ->and($types)->toContain('heading', 'list', 'quote', 'steps', 'cta')
            ->and(seededArticleWords($article))->toBeGreaterThanOrEqual(500, $slug);

        foreach ($blocks as $block) {
            if ($block['type'] === 'cta') {
                expect($destinations->resolve($block['data']['target'] ?? null))->not->toBeNull($slug);
            }
        }

        expect($article->seo_title)->not->toBeEmpty()
            ->and($article->seo_description)->not->toBeEmpty()
            ->and(mb_strlen($article->seo_title))->toBeLessThanOrEqual(70)
            ->and(mb_strlen($article->seo_description))->toBeLessThanOrEqual(170)
            ->and($article->seo_description)->not->toBe($article->excerpt);

        $expectedDate = now(config('app.timezone'))->subDays($daysAgo)->setTime(9, 0);
        expect($article->published_at->equalTo($expectedDate))->toBeTrue($slug.' '.$article->published_at)
            ->and($article->published_at->greaterThanOrEqualTo(now()->subDays(40)))->toBeTrue($slug)
            ->and($article->published_at->lessThanOrEqualTo(now()))->toBeTrue($slug)
            ->and($article->first_published_at->equalTo($article->published_at))->toBeTrue($slug);
    }
});

it('keeps the original covers and step images', function () {
    $this->seed(HealthEducationSeeder::class);

    $covers = [
        'la-importancia-de-los-chequeos-medicos' => 'chequeos-medicos',
        '5-habitos-para-una-vida-mas-saludable' => 'habitos-saludables',
        'como-reducir-el-estres-en-tu-dia-a-dia' => 'reducir-estres',
        'alimentacion-saludable-claves-para-tu-bienestar' => 'alimentacion-saludable',
        'como-mantener-una-presion-arterial-saludable' => 'presion-arterial',
        'como-prepararte-para-tus-estudios-de-laboratorio' => 'estudios-laboratorio',
        'cuidados-esenciales-para-la-salud-de-tus-hijos' => 'salud-infantil',
    ];

    foreach ($covers as $slug => $cover) {
        $article = BlogArticle::query()->where('slug', $slug)->with('cover')->firstOrFail();
        expect($article->cover?->public_id)->toBe('health-education/'.$cover.'.webp', $slug);
    }

    $stepImages = function (string $slug): array {
        $article = BlogArticle::query()->where('slug', $slug)->firstOrFail();
        $steps = collect($article->blocks())->firstWhere('type', 'steps');

        return collect($steps['data']['items'])
            ->pluck('media_id')
            ->map(fn ($id) => $id ? BlogMedia::query()->find($id)?->public_id : null)
            ->all();
    };

    expect($stepImages('5-habitos-para-una-vida-mas-saludable'))->toBe([
        'health-education/paso-alimentacion.webp',
        'health-education/paso-actividad.webp',
        'health-education/paso-descanso.webp',
        'health-education/paso-hidratacion.webp',
        'health-education/paso-salud-mental.webp',
    ])->and($stepImages('como-reducir-el-estres-en-tu-dia-a-dia'))->toBe([
        'health-education/paso-respiracion.webp',
        'health-education/paso-actividad.webp',
        'health-education/paso-organiza.webp',
        'health-education/paso-descanso.webp',
        'health-education/paso-familia.webp',
    ]);

    $this->get(route('blog.show', '5-habitos-para-una-vida-mas-saludable'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Blog/Show')->has('article.blocks', 9));
});
