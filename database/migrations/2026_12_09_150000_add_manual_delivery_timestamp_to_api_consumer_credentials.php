<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->timestamp('manual_revealed_at')->nullable()->after('revoked_at');
        });
    }

    public function down(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->dropColumn('manual_revealed_at');
        });
    }
};
