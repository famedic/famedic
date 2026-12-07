<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_media', function (Blueprint $table) {
            $table->id();
            $table->string('public_id')->unique();
            $table->string('kind', 16); // image | video | audio
            $table->string('resource_type', 16); // image | video (Cloudinary)
            $table->string('delivery_type', 16)->default('authenticated'); // authenticated | upload
            $table->string('status', 16)->default('pending'); // pending | ready
            $table->string('format', 16)->nullable();
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->decimal('duration', 10, 3)->nullable();
            $table->unsignedBigInteger('version')->nullable();
            $table->string('original_filename')->nullable();
            $table->foreignId('uploaded_by_administrator_id')->nullable()
                ->constrained('administrators')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unreferenced_since')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('unreferenced_since');
        });

        Schema::create('blog_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 160)->unique();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('blog_author_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('administrator_id')->nullable()->unique()
                ->constrained('administrators')->nullOnDelete();
            $table->string('display_name', 120);
            $table->string('slug', 160)->unique();
            $table->string('headline', 160)->nullable();
            $table->text('bio')->nullable();
            $table->foreignId('photo_media_id')->nullable()
                ->constrained('blog_media')->nullOnDelete();
            $table->string('photo_alt', 255)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('blog_articles', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200)->nullable();
            $table->string('slug', 160)->unique();
            $table->text('excerpt')->nullable();
            $table->foreignId('cover_media_id')->nullable()
                ->constrained('blog_media')->nullOnDelete();
            $table->string('cover_alt', 255)->nullable();
            $table->foreignId('blog_author_profile_id')->nullable()
                ->constrained('blog_author_profiles')->restrictOnDelete();
            $table->foreignId('blog_category_id')->nullable()
                ->constrained('blog_categories')->restrictOnDelete();
            $table->json('content')->nullable();
            $table->string('seo_title', 70)->nullable();
            $table->string('seo_description', 170)->nullable();
            $table->string('status', 16)->default('draft');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('first_published_at')->nullable();
            $table->foreignId('created_by_administrator_id')->nullable()
                ->constrained('administrators')->nullOnDelete();
            $table->foreignId('updated_by_administrator_id')->nullable()
                ->constrained('administrators')->nullOnDelete();
            $table->foreignId('published_by_administrator_id')->nullable()
                ->constrained('administrators')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'published_at']);
            $table->index(['blog_category_id', 'status', 'published_at']);
        });

        Schema::create('blog_article_media', function (Blueprint $table) {
            $table->foreignId('blog_article_id')->constrained('blog_articles')->cascadeOnDelete();
            $table->foreignId('blog_media_id')->constrained('blog_media')->restrictOnDelete();
            $table->primary(['blog_article_id', 'blog_media_id']);
        });

        Schema::create('blog_slug_redirects', function (Blueprint $table) {
            $table->id();
            $table->string('subject_type', 16); // article | category
            $table->string('old_slug', 160);
            $table->unsignedBigInteger('subject_id');
            $table->timestamps();

            $table->unique(['subject_type', 'old_slug']);
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_slug_redirects');
        Schema::dropIfExists('blog_article_media');
        Schema::dropIfExists('blog_articles');
        Schema::dropIfExists('blog_author_profiles');
        Schema::dropIfExists('blog_categories');
        Schema::dropIfExists('blog_media');
    }
};
