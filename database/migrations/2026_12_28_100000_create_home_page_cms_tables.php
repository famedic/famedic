<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('home_page_sections', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('title');
            $table->json('content');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('home_page_slides', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->text('subtitle')->nullable();
            $table->string('cta_label')->nullable();
            $table->string('cta_url')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('home_page_studies', function (Blueprint $table) {
            $table->id();
            $table->string('badge')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('original_price')->nullable();
            $table->string('price');
            $table->string('cta_label')->default('Comprar ahora');
            $table->string('cta_url')->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('home_page_packages', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('subtitle')->nullable();
            $table->string('image_path')->nullable();
            $table->string('secondary_image_path')->nullable();
            $table->json('items')->nullable();
            $table->string('original_price')->nullable();
            $table->string('price');
            $table->string('discount_percent')->nullable();
            $table->string('discount_label')->nullable();
            $table->string('cta_label')->default('Agregar Paquete');
            $table->string('cta_url')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('home_page_reviews', function (Blueprint $table) {
            $table->id();
            $table->string('author_name');
            $table->string('author_initial', 4)->nullable();
            $table->unsignedTinyInteger('rating')->default(5);
            $table->text('quote');
            $table->string('source_label')->default('Reseña de Google');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('home_page_articles', function (Blueprint $table) {
            $table->id();
            $table->string('badge')->default('ARTÍCULO DE SALUD');
            $table->string('title');
            $table->text('excerpt')->nullable();
            $table->string('image_path')->nullable();
            $table->string('url')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('home_page_articles');
        Schema::dropIfExists('home_page_reviews');
        Schema::dropIfExists('home_page_packages');
        Schema::dropIfExists('home_page_studies');
        Schema::dropIfExists('home_page_slides');
        Schema::dropIfExists('home_page_sections');
    }
};
