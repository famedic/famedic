<?php

namespace Database\Seeders\HealthEducation;

use App\Models\BlogCategory;
use Illuminate\Database\Seeder;

class HealthEducationTopicsSeeder extends Seeder
{
    public const TOPICS = [
        ['slug' => 'prevencion', 'name' => 'Prevención', 'icon' => 'heart-pulse', 'color' => 'blue', 'description' => 'Chequeos, detección oportuna y hábitos para anticiparte a las enfermedades.'],
        ['slug' => 'estudios-y-laboratorio', 'name' => 'Estudios y laboratorio', 'icon' => 'flask', 'color' => 'sky', 'description' => 'Qué miden tus estudios, cómo prepararte y cómo entender tus resultados.'],
        ['slug' => 'nutricion', 'name' => 'Nutrición', 'icon' => 'apple', 'color' => 'green', 'description' => 'Alimentación saludable y consejos prácticos para comer mejor.'],
        ['slug' => 'bienestar', 'name' => 'Bienestar', 'icon' => 'dumbbell', 'color' => 'purple', 'description' => 'Actividad física, descanso y hábitos para sentirte mejor cada día.'],
        ['slug' => 'salud-general', 'name' => 'Salud general', 'icon' => 'person', 'color' => 'indigo', 'description' => 'Información confiable sobre padecimientos comunes y su cuidado.'],
        ['slug' => 'salud-infantil', 'name' => 'Salud infantil', 'icon' => 'baby', 'color' => 'amber', 'description' => 'Cuidados, vacunas y desarrollo saludable de niñas y niños.'],
        ['slug' => 'salud-mental', 'name' => 'Salud mental', 'icon' => 'brain', 'color' => 'purple', 'description' => 'Manejo del estrés, emociones y bienestar emocional.'],
    ];

    public function run(): void
    {
        foreach (self::TOPICS as $index => $topic) {
            BlogCategory::query()->updateOrCreate(
                ['slug' => $topic['slug']],
                [...$topic, 'sort_order' => ($index + 1) * 10, 'is_active' => true],
            );
        }
    }
}
