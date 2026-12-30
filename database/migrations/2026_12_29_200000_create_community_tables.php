<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('community_categories')) {
            Schema::create('community_categories', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->string('slug', 140)->unique();
                $table->string('color', 32)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('community_events')) {
            Schema::create('community_events', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_category_id')
                    ->nullable()
                    ->constrained('community_categories')
                    ->nullOnDelete();
                $table->string('title', 200);
                $table->string('slug', 220)->unique();
                $table->text('summary')->nullable();
                $table->longText('description')->nullable();
                $table->string('event_type', 24)->default('presencial'); // presencial | en_linea | hibrido
                $table->dateTime('starts_at')->index();
                $table->dateTime('ends_at')->nullable()->index();
                $table->string('timezone', 64)->default('America/Mexico_City');
                $table->string('venue_name', 180)->nullable();
                $table->string('address', 300)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('map_url', 1024)->nullable();
                $table->string('online_url', 1024)->nullable();
                $table->string('registration_url', 1024)->nullable();
                $table->string('registration_label', 80)->default('Registrarme');
                $table->unsignedInteger('capacity')->nullable();
                $table->boolean('is_free')->default(true);
                $table->string('price_label', 80)->nullable();
                $table->string('cover_image_url', 1024)->nullable();
                $table->string('cover_cloudinary_public_id', 255)->nullable();
                $table->string('status', 20)->default('draft')->index(); // draft | published
                $table->boolean('is_featured')->default(false)->index();
                $table->dateTime('published_at')->nullable()->index();
                $table->string('seo_title', 200)->nullable();
                $table->string('seo_description', 320)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('community_event_media')) {
            Schema::create('community_event_media', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_event_id')
                    ->constrained('community_events')
                    ->cascadeOnDelete();
                $table->string('media_type', 16)->default('image'); // image | video
                $table->string('source', 24)->default('local'); // local | cloudinary | youtube | vimeo | url
                $table->string('url', 1024);
                $table->string('embed_url', 1024)->nullable();
                $table->string('thumbnail_url', 1024)->nullable();
                $table->string('cloudinary_public_id', 255)->nullable();
                $table->string('cloudinary_resource_type', 24)->nullable();
                $table->unsignedInteger('duration_seconds')->nullable();
                $table->string('caption', 255)->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['community_event_id', 'sort_order']);
            });
        }

        if (! Schema::hasTable('community_videos')) {
            Schema::create('community_videos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_category_id')
                    ->nullable()
                    ->constrained('community_categories')
                    ->nullOnDelete();
                $table->foreignId('community_event_id')
                    ->nullable()
                    ->constrained('community_events')
                    ->nullOnDelete();
                $table->string('title', 200);
                $table->string('slug', 220)->unique();
                $table->text('description')->nullable();
                $table->string('source', 24)->default('youtube'); // cloudinary | youtube | vimeo
                $table->string('url', 1024);
                $table->string('embed_url', 1024)->nullable();
                $table->string('thumbnail_url', 1024)->nullable();
                $table->string('cloudinary_public_id', 255)->nullable();
                $table->string('cloudinary_resource_type', 24)->nullable();
                $table->unsignedInteger('duration_seconds')->nullable();
                $table->boolean('is_featured')->default(false);
                $table->boolean('is_published')->default(true)->index();
                $table->dateTime('published_at')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('community_social_posts')) {
            Schema::create('community_social_posts', function (Blueprint $table) {
                $table->id();
                $table->string('platform', 24)->default('instagram'); // instagram | facebook | tiktok | linkedin | x | youtube | other
                $table->string('title', 180)->nullable();
                $table->string('url', 1024);
                $table->string('embed_url', 1024)->nullable();
                $table->text('caption')->nullable();
                $table->string('thumbnail_url', 1024)->nullable();
                $table->boolean('is_published')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('community_settings')) {
            Schema::create('community_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key', 100)->unique();
                $table->json('value')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('community_settings');
        Schema::dropIfExists('community_social_posts');
        Schema::dropIfExists('community_videos');
        Schema::dropIfExists('community_event_media');
        Schema::dropIfExists('community_events');
        Schema::dropIfExists('community_categories');
    }
};
