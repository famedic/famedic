<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Apunta a /comunidad los enlaces del Home que dicen "Comunidad" y todavía
 * mandan a la antigua URL de Educación en Salud (/educacion-en-salud o /blog).
 *
 * - Solo toca enlaces cuya etiqueta es "Comunidad" (menú del encabezado y del pie)
 *   y los enlaces de la sección "Únete a la Comunidad" (botón y "Próximos eventos").
 * - No toca enlaces de Comunidad que el admin haya cambiado a otra URL.
 * - No toca enlaces legítimos del blog (Artículos recientes, tarjetas de artículos).
 * - Idempotente: correrla de nuevo no cambia nada más.
 */
return new class extends Migration
{
    private const OLD_PATHS = ['educacion-en-salud', 'blog'];

    public function up(): void
    {
        if (! Schema::hasTable('home_page_sections')) {
            return;
        }

        foreach (DB::table('home_page_sections')->whereIn('key', ['header', 'footer', 'community'])->get() as $row) {
            $content = json_decode((string) $row->content, true);
            if (! is_array($content)) {
                continue;
            }

            $changed = false;

            if ($row->key === 'header' || $row->key === 'footer') {
                $listKey = $row->key === 'header' ? 'nav_links' : 'menu_links';
                if (isset($content[$listKey]) && is_array($content[$listKey])) {
                    foreach ($content[$listKey] as $i => $link) {
                        if (! is_array($link) || ! $this->isCommunityLabel($link['label'] ?? null)) {
                            continue;
                        }
                        if ($this->pointsToOldBlog($link['url'] ?? null)) {
                            $content[$listKey][$i]['url'] = '/comunidad';
                            $changed = true;
                        }
                    }
                }
            }

            if ($row->key === 'community') {
                if ($this->pointsToOldBlog($content['cta_url'] ?? null)) {
                    $content['cta_url'] = '/comunidad';
                    $changed = true;
                }
                if ($this->pointsToOldBlog($content['events_url'] ?? null)) {
                    $content['events_url'] = '/comunidad/eventos';
                    $changed = true;
                }
            }

            if ($changed) {
                DB::table('home_page_sections')->where('id', $row->id)->update([
                    'content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'updated_at' => now(),
                ]);
            }
        }

        // Slides del banner cuyo botón diga "Comunidad" y lleve al blog.
        if (Schema::hasTable('home_page_slides')) {
            foreach (DB::table('home_page_slides')->get(['id', 'cta_label', 'cta_url']) as $slide) {
                if ($this->isCommunityLabel($slide->cta_label) && $this->pointsToOldBlog($slide->cta_url)) {
                    DB::table('home_page_slides')->where('id', $slide->id)->update([
                        'cta_url' => '/comunidad',
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        // Migración de datos: no se revierte para no pisar ediciones posteriores del admin.
    }

    private function isCommunityLabel(mixed $label): bool
    {
        if (! is_string($label)) {
            return false;
        }

        return mb_strtolower(trim($label)) === 'comunidad';
    }

    private function pointsToOldBlog(mixed $url): bool
    {
        if (! is_string($url)) {
            return false;
        }

        $url = trim($url);
        if ($url === '' || str_starts_with($url, '#')) {
            return false;
        }

        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path)) {
            return false;
        }

        $segments = explode('/', trim(rawurldecode($path), '/'));
        $first = mb_strtolower($segments[0] ?? '');

        return in_array($first, self::OLD_PATHS, true);
    }
};
