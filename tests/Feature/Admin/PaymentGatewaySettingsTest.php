<?php

use App\Models\PaymentGateway;
use App\Models\User;
use App\Support\PaymentGatewayAvailability;
use Database\Seeders\PaymentGatewaySettingsSeeder;
use Spatie\Permission\Models\Permission;

function paymentGatewayAdmin(bool $allowed = true): User
{
    Permission::findOrCreate('payment-gateways.manage', 'web');

    $user = User::factory()->withCompleteProfile()->withAdministrator()->create([
        'documentation_accepted_at' => now(),
    ]);

    if ($allowed) {
        $user->administrator->givePermissionTo('payment-gateways.manage');
    }

    return $user->fresh('administrator');
}

function paymentGatewayCustomer(): User
{
    return User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ])->fresh('customer');
}

function disableEfevooPay(string $message = 'Pasarela en mantenimiento de prueba'): PaymentGateway
{
    $gateway = PaymentGateway::query()->updateOrCreate(
        ['slug' => PaymentGateway::EFEVOOPAY],
        [
            'name' => 'EfevooPay',
            'description' => 'Pasarela de tarjetas',
            'is_enabled' => false,
            'maintenance_message' => $message,
        ]
    );

    PaymentGatewayAvailability::flush();

    return $gateway;
}

it('seeds the efevoo gateway as enabled and grants the admin permission', function () {
    $this->seed(PaymentGatewaySettingsSeeder::class);

    $gateway = PaymentGateway::query()->where('slug', PaymentGateway::EFEVOOPAY)->first();

    expect($gateway)->not->toBeNull()
        ->and($gateway->is_enabled)->toBeTrue()
        ->and(Permission::query()->where('name', 'payment-gateways.manage')->exists())->toBeTrue();
});

it('lets an authorized admin open and update the gateway settings', function () {
    $this->seed(PaymentGatewaySettingsSeeder::class);

    $this->actingAs(paymentGatewayAdmin())
        ->get(route('admin.payment-gateways.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/PaymentGateways/Index')
            ->has('gateways', 1)
            ->where('gateways.0.slug', 'efevoopay')
            ->where('gateways.0.is_enabled', true)
        );

    $this->actingAs(paymentGatewayAdmin())
        ->patch(route('admin.payment-gateways.update'), [
            'gateways' => [
                [
                    'slug' => 'efevoopay',
                    'is_enabled' => false,
                    'maintenance_message' => 'Tarjetas en mantenimiento',
                ],
            ],
        ])
        ->assertRedirect(route('admin.payment-gateways.index'));

    expect(PaymentGateway::query()->where('slug', 'efevoopay')->first()->is_enabled)->toBeFalse()
        ->and(PaymentGatewayAvailability::efevooPayEnabled())->toBeFalse()
        ->and(PaymentGatewayAvailability::efevooPayMaintenanceMessage())->toBe('Tarjetas en mantenimiento');
});

it('forbids admins without the payment gateway permission', function () {
    $this->actingAs(paymentGatewayAdmin(false))
        ->get(route('admin.payment-gateways.index'))
        ->assertForbidden();
});

it('blocks card registration when efevoo is in maintenance', function () {
    disableEfevooPay('No se pueden registrar tarjetas ahora');

    $customer = paymentGatewayCustomer();

    $this->actingAs($customer)
        ->get(route('payment-methods.create'))
        ->assertRedirect(route('payment-methods.index'));

    $this->actingAs($customer)
        ->post(route('payment-methods.store'), [
            'card_number' => '4111111111111111',
            'exp_month' => '12',
            'exp_year' => '30',
            'cvv' => '123',
            'card_holder' => 'Cliente Prueba',
            'alias' => 'Personal',
            'terms_accepted' => '1',
        ])
        ->assertRedirect(route('payment-methods.index'));
});

it('keeps efevoo enabled by default when the settings row is missing', function () {
    expect(PaymentGatewayAvailability::efevooPayEnabled())->toBeTrue();
});

it('throws when a charge is attempted while efevoo is disabled', function () {
    disableEfevooPay('Mantenimiento de cobro');

    PaymentGatewayAvailability::ensureEfevooPayAvailable();
})->throws(\App\Exceptions\EfevooPaymentException::class, 'Mantenimiento de cobro');
