<?php

namespace App\Services\Blog;

use App\Models\BlogArticle;
use App\Models\BlogHomeSetting;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Illuminate\Validation\ValidationException;

/**
 * Home editable de Educación en Salud: textos del hero, CTA, boletín,
 * artículos recomendados e imagen principal. Si no hay fila guardada se usan
 * los valores por defecto (el módulo funciona sin ejecutar el seeder).
 */
class HealthEducationHome
{
    public const MAX_RECOMMENDED = 6;

    /** Campos de texto editables => longitud máxima. */
    public const TEXT_FIELDS = [
        'hero_badge' => 60,
        'hero_title' => 120,
        'hero_highlight' => 80,
        'hero_subtitle' => 300,
        'search_placeholder' => 120,
        'hero_image_alt' => 255,
        'topics_title' => 80,
        'articles_title' => 80,
        'cta_title' => 120,
        'cta_text' => 255,
        'cta_button' => 40,
        'newsletter_title' => 120,
        'newsletter_text' => 255,
        'newsletter_placeholder' => 80,
        'newsletter_button' => 40,
        'sidebar_cta_title' => 120,
        'sidebar_cta_text' => 255,
        'sidebar_cta_button' => 40,
        'article_cta_title' => 120,
        'article_cta_text' => 255,
        'article_cta_button' => 40,
    ];

    public function __construct(
        private readonly BlogMediaService $media,
        private readonly BlogCtaDestinations $destinations,
    ) {}

    public static function defaults(): array
    {
        return [
            'hero_badge' => 'Educación en Salud',
            'hero_title' => 'Aprende, previene y cuida',
            'hero_highlight' => 'tu salud',
            'hero_subtitle' => 'Guías, consejos y contenido confiable de especialistas para ti y tu familia.',
            'search_placeholder' => 'Buscar temas de salud, estudios o consejos...',
            'hero_image_alt' => 'Doctora sonriente con estetoscopio',
            'topics_title' => 'Explora por temas',
            'articles_title' => 'Artículos y guías recomendadas',
            'cta_title' => 'Más conocimiento para una mejor salud',
            'cta_text' => 'Descubre guías, recomendaciones y tips de especialistas.',
            'cta_button' => 'Explorar temas',
            'newsletter_title' => 'Recibe consejos de salud en tu correo',
            'newsletter_text' => 'Suscríbete y recibe nuestros artículos más recientes.',
            'newsletter_placeholder' => 'Tu correo electrónico',
            'newsletter_button' => 'Suscribirme',
            'sidebar_cta_title' => 'Más información para tu bienestar',
            'sidebar_cta_text' => 'Explora guías, consejos y recomendaciones de especialistas.',
            'sidebar_cta_button' => 'Explorar temas',
            'article_cta_title' => 'Agenda tu chequeo',
            'article_cta_text' => 'Consulta con un especialista y mantén el control de tu salud.',
            'article_cta_button' => 'Agendar ahora',
            'article_cta_target' => ['type' => 'membership'],
            'recommended_article_ids' => [],
        ];
    }

    public function record(): BlogHomeSetting
    {
        return BlogHomeSetting::home()->loadMissing('heroMedia');
    }

    public function settings(?BlogHomeSetting $record = null): array
    {
        $record ??= $this->record();
        $saved = is_array($record->settings) ? $record->settings : [];
        $settings = array_replace(self::defaults(), Arr::only($saved, array_keys(self::defaults())));

        foreach (self::TEXT_FIELDS as $key => $max) {
            if (! is_string($settings[$key]) || trim($settings[$key]) === '') {
                $settings[$key] = self::defaults()[$key];
            }
        }

        $settings['recommended_article_ids'] = collect($settings['recommended_article_ids'] ?? [])
            ->filter(fn ($id) => filter_var($id, FILTER_VALIDATE_INT))
            ->map(fn ($id) => (int) $id)->unique()->take(self::MAX_RECOMMENDED)->values()->all();

        return $settings;
    }

    /**
     * Datos públicos del home (textos + imagen + CTA resuelto).
     */
    public function present(): array
    {
        $record = $this->record();
        $settings = $this->settings($record);
        $hero = $this->media->present($record->heroMedia, 'content');
        $cta = $this->destinations->resolve($settings['article_cta_target'])
            ?? $this->destinations->resolve(['type' => 'membership']);

        return [
            ...Arr::except($settings, ['recommended_article_ids', 'article_cta_target']),
            'hero_image' => $hero ? ['url' => $hero['url'], 'alt' => $settings['hero_image_alt']] : null,
            'article_cta_href' => $cta['href'] ?? null,
        ];
    }

    /**
     * Artículos recomendados visibles en el orden elegido; si no hay
     * selección (o ya no son visibles) se completa con los más recientes.
     */
    public function recommendedArticles(int $limit = 3): \Illuminate\Support\Collection
    {
        $ids = $this->settings()['recommended_article_ids'];
        $selected = $ids === [] ? collect() : BlogArticle::query()->publiclyVisible()
            ->whereIn('id', $ids)->with(['category', 'author', 'cover'])->get()
            ->sortBy(fn (BlogArticle $article) => array_search($article->id, $ids, true))->values();

        if ($selected->count() < $limit) {
            $selected = $selected->concat(
                BlogArticle::query()->publiclyVisible()->whereNotIn('id', $selected->pluck('id'))
                    ->with(['category', 'author', 'cover'])
                    ->orderByDesc('published_at')->orderByDesc('id')
                    ->limit($limit - $selected->count())->get()
            );
        }

        return $selected->take($limit)->values();
    }

    /**
     * Datos para la pantalla de administración.
     */
    public function editorData(): array
    {
        $record = $this->record();

        return [
            'settings' => $this->settings($record),
            'hero_media_id' => $record->hero_media_id,
            'hero_media' => $this->media->presentForEditor($record->heroMedia),
            'updated_at' => $record->updated_at?->toIso8601String(),
        ];
    }

    public function save(array $input, User $actor, BlogContentValidator $validator): BlogHomeSetting
    {
        $record = $this->record();
        $settings = $this->settings($record);

        foreach (self::TEXT_FIELDS as $key => $max) {
            if (array_key_exists($key, $input)) {
                $settings[$key] = trim((string) $input[$key]);
            }
        }

        if (array_key_exists('article_cta_target', $input)) {
            try {
                $settings['article_cta_target'] = $input['article_cta_target']
                    ? $this->destinations->normalize($input['article_cta_target'])
                    : ['type' => 'membership'];
            } catch (InvalidArgumentException $exception) {
                throw ValidationException::withMessages(['article_cta_target' => $exception->getMessage()]);
            }
        }

        if (array_key_exists('recommended_article_ids', $input)) {
            $ids = collect($input['recommended_article_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->unique()->values();
            $existing = BlogArticle::query()->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->all();
            $settings['recommended_article_ids'] = $ids->filter(fn ($id) => in_array($id, $existing, true))
                ->take(self::MAX_RECOMMENDED)->values()->all();
        }

        $heroId = array_key_exists('hero_media_id', $input)
            ? $validator->assertUsableMedia($input['hero_media_id'], 'image', $actor, array_filter([$record->hero_media_id]), 'hero_media_id')
            : $record->hero_media_id;

        $previous = $record->hero_media_id;

        DB::transaction(function () use ($record, $settings, $heroId, $actor) {
            $record->forceFill([
                'key' => BlogHomeSetting::HOME,
                'settings' => $settings,
                'hero_media_id' => $heroId,
                'updated_by_administrator_id' => $actor->administrator?->id,
            ])->save();
        });

        $this->media->syncMedia(array_filter([$previous, $heroId]));

        return $record->refresh();
    }
}
