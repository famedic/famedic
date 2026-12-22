<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('newsletter_email_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->smallInteger('priority')->default(0);

            $table->string('subject', 200);
            $table->string('preheader', 255)->nullable();
            $table->string('theme_preset', 40)->default('classic');
            $table->string('primary_color', 20)->default('#1D6FE0');
            $table->string('accent_color', 20)->default('#0B2A5B');
            $table->string('background_color', 20)->default('#F4F7FB');

            $table->foreignId('banner_media_id')
                ->nullable()
                ->constrained('blog_media')
                ->nullOnDelete();

            $table->string('eyebrow_text', 120)->nullable();
            $table->string('greeting', 200);
            $table->text('intro_text')->nullable();
            $table->text('body_text')->nullable();

            $table->boolean('show_source_context')->default(true);
            $table->boolean('show_recommended_articles')->default(true);

            $table->string('cta_label', 80)->nullable();
            $table->string('cta_url', 500)->nullable();
            $table->text('footer_text')->nullable();

            $table->timestamps();

            $table->index(['is_active', 'is_default', 'starts_at', 'ends_at'], 'newsletter_tpl_schedule_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('newsletter_email_templates');
    }
};
