<?php

namespace Database\Seeders;

use Database\Seeders\HealthEducation\HealthEducationArticlesSeeder;
use Database\Seeders\HealthEducation\HealthEducationHomeSeeder;
use Database\Seeders\HealthEducation\HealthEducationTopicsSeeder;
use Illuminate\Database\Seeder;

/**
 * Educación en Salud: temas, artículos con imágenes y home editable.
 *
 *   php artisan db:seed --class=HealthEducationSeeder
 *
 * Idempotente: se puede ejecutar varias veces (updateOrCreate por slug).
 */
class HealthEducationSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            HealthEducationTopicsSeeder::class,
            HealthEducationArticlesSeeder::class,
            HealthEducationHomeSeeder::class,
        ]);
    }
}
