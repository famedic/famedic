<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega "Educación en Salud" (/educacion-en-salud) al menú superior (header)
 * y al menú del pie de página (footer) en home_page_sections si aún no existe
 * ningún enlace que apunte a /educacion-en-salud.
 *
 * - Conserva intactas las demás ediciones hechas desde el admin.
 * - Inserta el elemento justo después de "Comunidad" (o antes de "FAQ", o al final).
 * - Idempotente: ejecutarla de nuevo no duplica ni modifica nada.
 */
return new class extends Migration
{
    private const TARGET_URL = '/educacion-en-salud';

    private const TARGET_LABEL = 'Educación en Salud';

    public function up(): void
    {
        if (! Schema::hasTable('home_page_sections')) {
            return;
        }

        foreach (DB::table('home_page_sections')->whereIn('key', ['header', 'footer'])->get() as $row) {
            $content = json_decode((string) $row->content, true);
            if (! is_array($content)) {
                continue;
            }

            $listKey = $row->key === 'header' ? 'nav_links' : 'menu_links';
            $links = $content[$listKey] ?? null;
            if (! is_array($links)) {
                continue;
            }

            if ($this->alreadyHasHealthEducation($links)) {
                continue;
            }

            $newItem = [
                'label' => self::TARGET_LABEL,
                'url' => self::TARGET_URL,
            ];

            $insertAt = $this->findInsertIndex($links);
            array_splice($links, $insertAt, 0, [$newItem]);
            $content[$listKey] = array_values($links);

            DB::table('home_page_sections')->where('id', $row->id)->update([
                'content' => json_encode($content, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Migración de datos: no se revierte para no pisar ediciones posteriores del admin.
    }

    private function alreadyHasHealthEducation(array $links): bool
    {
        foreach ($links as $link) {
            if (! is_array($link)) {
                continue;
            }
            $url = $link['url'] ?? null;
            if (! is_string($url)) {
                continue;
            }
            $path = parse_url(trim($url), PHP_URL_PATH);
            if (! is_string($path)) {
                continue;
            }
            $normalized = mb_strtolower(trim(rawurldecode($path), '/'));
            if ($normalized === 'educacion-en-salud' || str_starts_with($normalized, 'educacion-en-salud/')) {
                return true;
            }
        }

        return false;
    }

    private function findInsertIndex(array $links): int
    {
        foreach ($links as $i => $link) {
            if (! is_array($link)) {
                continue;
            }
            $url = mb_strtolower(trim((string) ($link['url'] ?? '')));
            $label = mb_strtolower(trim((string) ($link['label'] ?? '')));
            if ($url === '/comunidad' || $label === 'comunidad') {
                return $i + 1;
            }
        }

        foreach ($links as $i => $link) {
            if (! is_array($link)) {
                continue;
            }
            $url = mb_strtolower(trim((string) ($link['url'] ?? '')));
            $label = mb_strtolower(trim((string) ($link['label'] ?? '')));
            if ($url === '#faq' || $label === 'faq') {
                return $i;
            }
        }

        return count($links);
    }
};
