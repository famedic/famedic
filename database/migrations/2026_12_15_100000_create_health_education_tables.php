<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Educación en Salud (evolución del blog):
 * - Temas con icono, color y orden.
 * - Ajustes editables del home del módulo (una fila JSON).
 * - Suscriptores del boletín.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_categories', function (Blueprint $table) {
            $table->string('icon', 40)->nullable()->after('description');
            $table->string('color', 20)->nullable()->after('icon');
            $table->unsignedSmallInteger('sort_order')->default(0)->after('color');
        });

        Schema::create('blog_home_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->json('settings')->nullable();
            $table->foreignId('hero_media_id')->nullable()
                ->constrained('blog_media')->nullOnDelete();
            $table->foreignId('updated_by_administrator_id')->nullable()
                ->constrained('administrators')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 255)->unique();
            $table->string('name', 120)->nullable();
            $table->string('source', 60)->default('health_education');
            $table->string('source_url', 500)->nullable();
            $table->foreignId('blog_article_id')->nullable()
                ->constrained('blog_articles')->nullOnDelete();
            $table->string('status', 16)->default('active'); // active | unsubscribed
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('subscribed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'subscribed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_subscribers');
        Schema::dropIfExists('blog_home_settings');

        Schema::table('blog_categories', function (Blueprint $table) {
            $table->dropColumn(['icon', 'color', 'sort_order']);
        });
    }
};
