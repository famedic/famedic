<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->foreignId('qa_binding_id')->nullable()->after('qa_personal_access_token_id')->constrained('api_consumer_token_bindings')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->dropForeign(['qa_binding_id']);
            $table->dropColumn('qa_binding_id');
        });
    }
};
