<?php

use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('efevoo_gateway_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->uuid('correlation_id')->unique();
            $table->string('operation', 40);
            $table->string('purpose', 40)->nullable();
            $table->string('status', 40)->default('initiated');
            $table->boolean('sent_to_processor')->default(false);
            $table->boolean('is_mock')->default(false);
            $table->boolean('amount_anomaly')->default(false);
            $table->unsignedInteger('amount_cents')->nullable();
            $table->unsignedInteger('expected_amount_cents')->nullable();
            $table->foreignId('customer_id')->nullable()->index();
            $table->foreignId('user_id')->nullable()->index();
            $table->foreignId('token_id')->nullable()->index();
            $table->foreignId('payment_attempt_id')->nullable()->index();
            $table->string('card_last_four', 4)->nullable()->index();
            $table->string('reference')->nullable()->index();
            $table->string('processor_transaction_id')->nullable()->index();
            $table->string('processor_code', 20)->nullable();
            $table->string('processor_message')->nullable();
            $table->string('source_channel', 20)->nullable()->index();
            $table->string('source_name')->nullable();
            $table->string('app_env', 30)->nullable();
            $table->string('request_ip', 45)->nullable();
            $table->string('http_method', 10)->nullable();
            $table->string('http_path')->nullable();
            $table->json('anomaly_flags')->nullable();
            $table->json('context')->nullable();
            $table->json('processor_response')->nullable();
            $table->timestamp('initiated_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['operation', 'initiated_at']);
            $table->index(['amount_anomaly', 'initiated_at']);
        });

        $hasDescription = Schema::hasColumn((new Permission)->getTable(), 'description');
        $permission = Permission::firstOrCreate(
            ['name' => 'efevoo-audit.manage', 'guard_name' => 'web'],
            $hasDescription ? ['description' => 'Ver auditoría de cobros y tokenizaciones Efevoo'] : []
        );

        $adminRole = Role::where('name', 'Administrador')->first();
        if ($adminRole && ! $adminRole->hasPermissionTo($permission)) {
            $adminRole->givePermissionTo($permission);
        }

        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        Schema::dropIfExists('efevoo_gateway_audit_logs');

        Permission::where('name', 'efevoo-audit.manage')->where('guard_name', 'web')->delete();

        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }
};
