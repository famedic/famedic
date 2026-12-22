<?php

use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laboratory_original_payment_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('laboratory_purchase_id');
            $table->unsignedBigInteger('transaction_id');
            $table->unsignedBigInteger('administrator_user_id')->nullable();
            $table->string('financial_status', 40);
            $table->string('provider', 32)->nullable();
            $table->string('provider_verification_reference', 120);
            $table->text('reason');
            $table->json('transaction_snapshot');
            $table->json('historical_refund_response')->nullable();
            $table->boolean('gda_absence_verified')->default(false);
            $table->string('gda_verification_reference', 120)->nullable();
            $table->text('gda_verification_reason')->nullable();
            $table->timestamp('reconciled_at');
            $table->timestamp('correction_applied_at')->nullable();
            $table->unsignedBigInteger('correction_applied_by')->nullable();
            $table->json('correction_snapshot')->nullable();
            $table->timestamps();

            $table->index(['laboratory_purchase_id', 'reconciled_at'], 'lab_orig_pay_recon_purchase_idx');
            $table->index('transaction_id', 'lab_orig_pay_recon_tx_idx');

            $table->foreign('laboratory_purchase_id', 'lab_orig_pay_recon_purchase_fk')
                ->references('id')->on('laboratory_purchases')->cascadeOnDelete();
            $table->foreign('administrator_user_id', 'lab_orig_pay_recon_admin_fk')
                ->references('id')->on('users')->nullOnDelete();
            $table->foreign('correction_applied_by', 'lab_orig_pay_recon_corrector_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        Schema::create('laboratory_original_payment_recoveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('correlation_id');
            $table->unsignedBigInteger('laboratory_purchase_id');
            $table->unsignedBigInteger('transaction_id')->nullable();
            $table->unsignedBigInteger('reconciliation_id')->nullable();
            $table->unsignedBigInteger('administrator_user_id')->nullable();
            $table->string('method', 40)->default('original_payment');
            $table->text('reason');
            $table->string('status', 40);
            $table->string('failure_stage', 60)->nullable();
            $table->string('exception_class', 160)->nullable();
            $table->json('previous_purchase_state')->nullable();
            $table->json('previous_transaction_state')->nullable();
            $table->json('gda_result_summary')->nullable();
            $table->string('gda_order_id', 64)->nullable();
            $table->json('posterior_state')->nullable();
            $table->timestamps();

            $table->index(['laboratory_purchase_id', 'created_at'], 'lab_orig_pay_rec_purchase_idx');
            $table->unique('correlation_id', 'lab_orig_pay_rec_correlation_uq');

            $table->foreign('laboratory_purchase_id', 'lab_orig_pay_rec_purchase_fk')
                ->references('id')->on('laboratory_purchases')->cascadeOnDelete();
            $table->foreign('reconciliation_id', 'lab_orig_pay_rec_recon_fk')
                ->references('id')->on('laboratory_original_payment_reconciliations')->nullOnDelete();
            $table->foreign('administrator_user_id', 'lab_orig_pay_rec_admin_fk')
                ->references('id')->on('users')->nullOnDelete();
        });

        $extra = Schema::hasColumn((new Permission)->getTable(), 'description') ? [
            'description' => 'Recuperar pedidos GDA fallidos usando el pago original conciliado',
        ] : [];

        Permission::firstOrCreate(
            ['name' => 'laboratory-purchases.manage.recover-gda-original-payment', 'guard_name' => 'web'],
            array_merge(['permission_id' => null], $extra)
        );

        foreach (['superadmin', 'Administrador'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            if ($role && ! $role->hasPermissionTo('laboratory-purchases.manage.recover-gda-original-payment')) {
                $role->givePermissionTo('laboratory-purchases.manage.recover-gda-original-payment');
            }
        }

        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    public function down(): void
    {
        Schema::dropIfExists('laboratory_original_payment_recoveries');
        Schema::dropIfExists('laboratory_original_payment_reconciliations');

        $permission = Permission::where('name', 'laboratory-purchases.manage.recover-gda-original-payment')
            ->where('guard_name', 'web')
            ->first();

        if ($permission) {
            $permission->delete();
        }
    }
};
