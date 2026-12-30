<?php

namespace Database\Seeders;

use App\Models\PaymentGateway;
use App\Models\Permission;
use App\Models\Role;
use App\Support\PaymentGatewayAvailability;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class PaymentGatewaySettingsSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPermission();
        $this->seedGateways();
        PaymentGatewayAvailability::flush();
    }

    private function seedPermission(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }

        $extra = Schema::hasColumn('permissions', 'description') ? [
            'description' => 'Activar o desactivar pasarelas de pago',
        ] : [];

        Permission::firstOrCreate(
            ['name' => 'payment-gateways.manage', 'guard_name' => 'web'],
            array_merge(['permission_id' => null], $extra)
        );

        $adminRole = Role::query()->where('name', 'Administrador')->first();
        if ($adminRole && ! $adminRole->hasPermissionTo('payment-gateways.manage')) {
            $adminRole->givePermissionTo('payment-gateways.manage');
        }

        app('cache')
            ->store(config('permission.cache.store') != 'default' ? config('permission.cache.store') : null)
            ->forget(config('permission.cache.key'));
    }

    private function seedGateways(): void
    {
        if (! Schema::hasTable('payment_gateways')) {
            $this->command?->error('Falta la tabla payment_gateways. Ejecuta php artisan migrate --force antes del seeder.');

            return;
        }

        PaymentGateway::query()->firstOrCreate(
            ['slug' => PaymentGateway::EFEVOOPAY],
            [
                'name' => 'EfevooPay',
                'description' => 'Pasarela de tarjetas para registrar métodos de pago y cobrar pedidos o membresías.',
                'is_enabled' => true,
                'maintenance_message' => PaymentGatewayAvailability::DEFAULT_EFEVOO_MAINTENANCE_MESSAGE,
            ]
        );
    }
}
