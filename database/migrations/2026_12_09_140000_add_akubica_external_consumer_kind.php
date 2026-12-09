<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement("ALTER TABLE api_consumers MODIFY kind ENUM('leo','native','akubica') NOT NULL");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        if (DB::table('api_consumers')->where('kind', 'akubica')->exists()) {
            throw new RuntimeException('Cannot remove akubica consumer kind while records exist');
        }

        DB::statement("ALTER TABLE api_consumers MODIFY kind ENUM('leo','native') NOT NULL");
    }
};
