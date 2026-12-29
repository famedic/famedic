<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contenido inicial de la página de inicio (CMS home_page_*).
 *
 * Ejecutar en Forge (db:seed está bloqueado por UnsafeDatabaseCommandGuard):
 *
 *   php artisan tinker --execute="app(\Database\Seeders\HomePageContentSeeder::class)->run();"
 *
 * Idempotente y seguro en producción:
 * - inserta secciones que falten (por key);
 * - en secciones existentes solo agrega claves de contenido que falten, sin pisar ediciones del admin;
 * - inserta slides, estudios, paquetes, reseñas y artículos solo si esa tabla está vacía.
 *
 * Para reemplazar el contenido con el de esta semilla, de forma explícita:
 *
 *   php artisan tinker --execute="app(\Database\Seeders\HomePageContentSeeder::class)->run(true);"
 */
class HomePageContentSeeder extends Seeder
{
    public function run(bool $force = false): void
    {
        if (! Schema::hasTable('home_page_sections')) {
            $this->command?->warn('HomePageContentSeeder: faltan las tablas home_page_*. Ejecuta php artisan migrate --force primero.');

            return;
        }

        $data = require database_path('seeders/data/home_page_content.php');
        $now = now();

        DB::transaction(function () use ($data, $force, $now) {
            $this->seedSections($data['sections'], $force, $now);
            $this->seedCollection('home_page_slides', $data['slides'], $force, $now);
            $this->seedCollection('home_page_studies', $data['studies'], $force, $now, ['items']);
            $this->seedCollection('home_page_packages', $data['packages'], $force, $now, ['items']);
            $this->seedCollection('home_page_reviews', $data['reviews'], $force, $now);
            $this->seedCollection('home_page_articles', $data['articles'], $force, $now);
        });
    }

    /**
     * @param  list<array<string, mixed>>  $sections
     */
    private function seedSections(array $sections, bool $force, mixed $now): void
    {
        foreach ($sections as $section) {
            $existing = DB::table('home_page_sections')->where('key', $section['key'])->first();

            if (! $existing) {
                DB::table('home_page_sections')->insert([
                    'key' => $section['key'],
                    'title' => $section['title'],
                    'content' => json_encode($section['content'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'is_active' => $section['is_active'],
                    'sort_order' => $section['sort_order'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                continue;
            }

            if ($force) {
                DB::table('home_page_sections')->where('id', $existing->id)->update([
                    'title' => $section['title'],
                    'content' => json_encode($section['content'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'is_active' => $section['is_active'],
                    'sort_order' => $section['sort_order'],
                    'updated_at' => $now,
                ]);

                continue;
            }

            $saved = json_decode($existing->content ?? '[]', true);
            if (! is_array($saved)) {
                $saved = [];
            }

            $merged = $saved;
            $changed = false;
            foreach ($section['content'] as $key => $value) {
                if (! array_key_exists($key, $merged)) {
                    $merged[$key] = $value;
                    $changed = true;
                }
            }

            if ($changed) {
                DB::table('home_page_sections')->where('id', $existing->id)->update([
                    'content' => json_encode($merged, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'updated_at' => $now,
                ]);
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $jsonColumns
     */
    private function seedCollection(string $table, array $rows, bool $force, mixed $now, array $jsonColumns = []): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $count = DB::table($table)->count();
        if ($count > 0 && ! $force) {
            return;
        }

        if ($force && $count > 0) {
            DB::table($table)->delete();
        }

        foreach ($rows as $row) {
            $insert = $row;
            foreach ($jsonColumns as $column) {
                if (array_key_exists($column, $insert) && is_array($insert[$column])) {
                    $insert[$column] = json_encode($insert[$column], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }
            $insert['created_at'] = $now;
            $insert['updated_at'] = $now;
            DB::table($table)->insert($insert);
        }
    }
}
