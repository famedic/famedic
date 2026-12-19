<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_community_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('comments_enabled')->default(true);
            $table->boolean('comments_visible')->default(true);
            $table->boolean('comments_allow_visitors')->default(true);
            $table->boolean('comments_require_moderation')->default(true);
            $table->boolean('reactions_enabled')->default(true);
            $table->foreignId('updated_by_administrator_id')
                ->nullable()
                ->constrained('administrators')
                ->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('blog_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_article_id')
                ->constrained('blog_articles')
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('author_name', 120);
            $table->string('author_email', 160)->nullable();
            $table->text('body');
            $table->string('status', 20)->default('pending')->index();
            $table->foreignId('moderated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('moderated_at')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamps();

            $table->index(['blog_article_id', 'status', 'created_at'], 'blog_comments_article_status_created_idx');
        });

        Schema::create('blog_article_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_article_id')
                ->constrained('blog_articles')
                ->cascadeOnDelete();
            $table->string('reaction_type', 32);
            $table->foreignId('user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('visitor_token', 64)->nullable();
            $table->timestamps();

            $table->unique(['blog_article_id', 'reaction_type', 'user_id'], 'blog_reactions_article_type_user_uq');
            $table->unique(['blog_article_id', 'reaction_type', 'visitor_token'], 'blog_reactions_article_type_visitor_uq');
            $table->index(['blog_article_id', 'reaction_type'], 'blog_reactions_article_type_idx');
        });

        Schema::table('blog_articles', function (Blueprint $table) {
            $table->string('comments_mode', 20)->default('inherit')->after('seo_description');
            $table->string('reactions_mode', 20)->default('inherit')->after('comments_mode');
        });
    }

    public function down(): void
    {
        Schema::table('blog_articles', function (Blueprint $table) {
            $table->dropColumn(['comments_mode', 'reactions_mode']);
        });

        Schema::dropIfExists('blog_article_reactions');
        Schema::dropIfExists('blog_comments');
        Schema::dropIfExists('blog_community_settings');
    }
};
