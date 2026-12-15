<?php

namespace Database\Seeders\HealthEducation;

use App\Models\BlogArticle;
use App\Models\BlogHomeSetting;
use App\Services\Blog\HealthEducationHome;
use Illuminate\Database\Seeder;

/**
 * Ajustes del home de Educación en Salud: textos por defecto, imagen del hero
 * y artículos recomendados. Conserva los textos ya editados en el admin.
 */
class HealthEducationHomeSeeder extends Seeder
{
    use SeedsHealthEducationMedia;

    public const RECOMMENDED = [
        '5-habitos-para-una-vida-mas-saludable',
        'alimentacion-saludable-claves-para-tu-bienestar',
        'la-importancia-de-los-chequeos-medicos',
    ];

    public function run(): void
    {
        $hero = $this->seedImage('hero-doctor');
        $record = BlogHomeSetting::home();
        $current = is_array($record->settings) ? $record->settings : [];

        $recommended = BlogArticle::query()->whereIn('slug', self::RECOMMENDED)->pluck('id', 'slug');
        $ids = collect(self::RECOMMENDED)->map(fn ($slug) => $recommended[$slug] ?? null)->filter()->values()->all();

        $record->forceFill([
            'key' => BlogHomeSetting::HOME,
            'settings' => array_replace(HealthEducationHome::defaults(), $current, empty($current['recommended_article_ids']) ? ['recommended_article_ids' => $ids] : []),
            'hero_media_id' => $record->hero_media_id ?: $hero->id,
        ])->save();
    }
}
