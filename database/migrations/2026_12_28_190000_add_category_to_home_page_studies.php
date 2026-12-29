<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_page_studies', function (Blueprint $table) {
            if (!Schema::hasColumn('home_page_studies', 'category')) {
                $table->string('category')->nullable()->after('description');
            }
            if (!Schema::hasColumn('home_page_studies', 'cart_url')) {
                $table->string('cart_url', 500)->nullable()->after('cta_url');
            }
        });

        $defaults = \App\Services\HomePageContentService::defaultStudies();
        $rows = DB::table('home_page_studies')->orderBy('sort_order')->orderBy('id')->get();

        $oldUrls = [
            'Paquete Perfil Diabético' => '/laboratory-brand-selection?search=Perfil+Diabetico',
            'Paquete Perfil Tiroideo' => '/laboratory-brand-selection?search=Perfil+Tiroideo',
            'Perfil Hombre' => '/laboratory-brand-selection?search=Perfil+Hombre',
            'Perfil Mujer menor de 40' => '/laboratory-brand-selection?search=Perfil+Mujer',
            'Perfil Mujer mayor de 40' => '/laboratory-brand-selection?search=Perfil+Mujer',
            'Chequeo General Plus' => '/laboratory-brand-selection?search=Chequeo+General',
        ];

        $checkups = array_values(array_filter($defaults, fn ($d) => $d['category'] === 'Check ups'));
        $stillSeeded = $rows->count() === count($checkups);
        if ($stillSeeded) {
            foreach ($rows->values() as $i => $row) {
                $d = $checkups[$i];
                if ($row->title !== $d['title'] || $row->description !== $d['description'] || $row->price !== $d['price']) {
                    $stillSeeded = false;
                    break;
                }
            }
        }

        foreach ($rows as $row) {
            $update = [];
            if ($row->category === null || $row->category === '') {
                $update['category'] = 'Check ups';
            }
            if ($stillSeeded && isset($oldUrls[$row->title]) && $row->cta_url === $oldUrls[$row->title]) {
                foreach ($checkups as $match) {
                    if ($match['title'] === $row->title) {
                        $update['cta_url'] = $match['cta_url'];
                        $update['cart_url'] = $match['cart_url'];
                    }
                }
            }
            if ($update) {
                DB::table('home_page_studies')->where('id', $row->id)->update($update);
            }
        }

        // Solo si las tarjetas siguen siendo exactamente las 6 sembradas,
        // agregar los estudios de las demás categorías de Framer.
        if ($stillSeeded) {
            $now = now();
            foreach ($defaults as $d) {
                if ($d['category'] === 'Check ups') {
                    continue;
                }
                DB::table('home_page_studies')->insert(array_merge($d, [
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        if (Schema::hasTable('home_page_sections')) {
            $section = DB::table('home_page_sections')->where('key', 'promo_search')->first();
            if ($section) {
                $content = json_decode($section->content ?? '[]', true) ?: [];
                $changed = false;
                if (($content['search_placeholder'] ?? null) === 'Encuentra tu estudio') {
                    $content['search_placeholder'] = 'Encuentra tu estudio…';
                    $changed = true;
                }
                if (($content['search_action_url'] ?? null) === '/laboratory-brand-selection') {
                    // En Framer "Buscar" no navega (searchUrl vacío): el texto filtra las tarjetas.
                    $content['search_action_url'] = '';
                    $changed = true;
                }
                if (!array_key_exists('heading_highlight', $content)) {
                    $content['heading_highlight'] = 'Descuentos reales';
                    $changed = true;
                }
                if ($changed) {
                    DB::table('home_page_sections')->where('id', $section->id)->update([
                        'content' => json_encode($content, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('home_page_studies', function (Blueprint $table) {
            foreach (['category', 'cart_url'] as $col) {
                if (Schema::hasColumn('home_page_studies', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
