<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->boolean('qa_pat_created_by_bootstrap')->default(false)->after('qa_binding_id');
        });
    }

    public function down(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->dropColumn('qa_pat_created_by_bootstrap');
        });
    }
};
