<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_search_logs', function (Blueprint $table) {
            $table->id();
            $table->string('query', 160);
            $table->string('normalized_query', 160)->index();
            $table->string('topic_slug', 120)->nullable();
            $table->unsignedInteger('results_count')->default(0)->index();
            $table->string('source', 32)->default('page');
            $table->foreignId('clicked_article_id')
                ->nullable()
                ->constrained('blog_articles')
                ->nullOnDelete();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_search_logs');
    }
};
