<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->foreignId('qa_personal_access_token_id')->nullable()->after('personal_access_token_id')->constrained('personal_access_tokens')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('api_consumer_credentials', function (Blueprint $table): void {
            $table->dropForeign(['qa_personal_access_token_id']);
            $table->dropColumn('qa_personal_access_token_id');
        });
    }
};
