<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_article_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_article_id')->constrained('blog_articles')->cascadeOnDelete();
            $table->string('event_type', 32);
            $table->string('visitor_token', 64)->nullable()->index();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('session_key', 64)->nullable()->index();
            $table->string('source', 32)->default('direct');
            $table->string('referrer_host', 191)->nullable();
            $table->unsignedTinyInteger('scroll_depth')->nullable();
            $table->unsignedSmallInteger('read_seconds')->nullable();
            $table->string('cta_label', 160)->nullable();
            $table->string('cta_destination', 255)->nullable();
            $table->string('cta_position', 64)->nullable();
            $table->string('device_type', 16)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();

            $table->index(['event_type', 'occurred_at'], 'blog_events_type_occurred_idx');
            $table->index(['blog_article_id', 'event_type', 'occurred_at'], 'blog_events_article_type_occurred_idx');
            $table->index(['blog_article_id', 'visitor_token', 'event_type', 'occurred_at'], 'blog_events_article_visitor_type_idx');
            $table->index(['blog_article_id', 'user_id', 'event_type', 'occurred_at'], 'blog_events_article_user_type_idx');
            $table->index(['blog_article_id', 'session_key', 'event_type'], 'blog_events_article_session_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_article_events');
    }
};
