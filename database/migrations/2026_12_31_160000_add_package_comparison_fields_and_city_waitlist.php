<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('laboratory_tests', function (Blueprint $table) {
            if (! Schema::hasColumn('laboratory_tests', 'package_group_key')) {
                $table->string('package_group_key', 80)->nullable()->index()->after('laboratory_test_category_id');
            }
            if (! Schema::hasColumn('laboratory_tests', 'package_subcategory')) {
                $table->string('package_subcategory', 60)->nullable()->index()->after('package_group_key');
            }
            if (! Schema::hasColumn('laboratory_tests', 'fasting_hours')) {
                $table->unsignedTinyInteger('fasting_hours')->nullable()->after('package_subcategory');
            }
            if (! Schema::hasColumn('laboratory_tests', 'results_delivery_hours')) {
                $table->unsignedSmallInteger('results_delivery_hours')->nullable()->after('fasting_hours');
            }
            if (! Schema::hasColumn('laboratory_tests', 'results_delivery_label')) {
                $table->string('results_delivery_label', 60)->nullable()->after('results_delivery_hours');
            }
            if (! Schema::hasColumn('laboratory_tests', 'home_sampling_available')) {
                $table->boolean('home_sampling_available')->default(false)->index()->after('results_delivery_label');
            }
            if (! Schema::hasColumn('laboratory_tests', 'home_sampling_price_cents')) {
                $table->unsignedInteger('home_sampling_price_cents')->nullable()->after('home_sampling_available');
            }
            if (! Schema::hasColumn('laboratory_tests', 'is_featured_package')) {
                $table->boolean('is_featured_package')->default(false)->index()->after('home_sampling_price_cents');
            }
        });

        if (! Schema::hasTable('city_coverage_waitlist')) {
            Schema::create('city_coverage_waitlist', function (Blueprint $table) {
                $table->id();
                $table->string('email', 190);
                $table->string('city_name', 120);
                $table->string('state_name', 120)->nullable();
                $table->string('ip_address', 45)->nullable();
                $table->timestamps();

                $table->unique(['email', 'city_name']);
            });
        }

        // Update home_page_sections packages_header view_all_url if still pointing to default
        if (Schema::hasTable('home_page_sections')) {
            $section = DB::table('home_page_sections')->where('key', 'packages_header')->first();
            if ($section && $section->content) {
                $content = json_decode($section->content, true);
                if (is_array($content) && (($content['view_all_url'] ?? null) === '/laboratory-brand-selection')) {
                    $content['view_all_url'] = '/paquetes';
                    DB::table('home_page_sections')
                        ->where('id', $section->id)
                        ->update(['content' => json_encode($content, JSON_UNESCAPED_UNICODE)]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('city_coverage_waitlist');

        Schema::table('laboratory_tests', function (Blueprint $table) {
            $cols = [
                'is_featured_package',
                'home_sampling_price_cents',
                'home_sampling_available',
                'results_delivery_label',
                'results_delivery_hours',
                'fasting_hours',
                'package_subcategory',
                'package_group_key',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('laboratory_tests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
