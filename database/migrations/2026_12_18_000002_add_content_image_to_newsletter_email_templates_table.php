<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('newsletter_email_templates', function (Blueprint $table) {
            $table->foreignId('content_media_id')
                ->nullable()
                ->after('banner_media_id')
                ->constrained('blog_media')
                ->nullOnDelete();

            $table->string('content_image_caption', 255)
                ->nullable()
                ->after('content_media_id');
        });
    }

    public function down(): void
    {
        Schema::table('newsletter_email_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('content_media_id');
            $table->dropColumn('content_image_caption');
        });
    }
};
