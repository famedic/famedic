<?php

use App\Enums\GdaOrderStatus;
use App\Enums\Gender;
use App\Enums\LaboratoryBrand;
use App\Models\Customer;
use App\Models\LaboratoryPurchase;
use App\Models\RegularAccount;
use App\Models\User;
use Database\Seeders\LabPackagesSeeder;
use Inertia\Testing\AssertableInertia as Assert;

function createVerifiedCustomer(): array
{
    $user = User::factory()->create([
        'name' => 'Paciente',
        'paternal_lastname' => 'Prueba',
        'maternal_lastname' => 'Portal',
        'phone' => '8112345678',
        'phone_country' => 'MX',
        'birth_date' => '1992-05-15',
        'gender' => Gender::MALE,
        'email_verified_at' => now(),
        'phone_verified_at' => now(),
        'documentation_accepted_at' => now(),
    ]);
    $account = RegularAccount::create();
    $customer = Customer::factory()->for($user)->create([
        'customerable_type' => RegularAccount::class,
        'customerable_id' => $account->id,
    ]);

    return [$user, $customer];
}

test('guests visiting /home are redirected to login', function () {
    $this->get('/home')->assertRedirect('/login');
});

test('authenticated customer with no orders renders portal empty state on /home', function () {
    $this->seed(LabPackagesSeeder::class);

    [$user] = createVerifiedCustomer();

    $this->actingAs($user)
        ->get('/home')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->has('homeShell.header')
            ->has('recommendedPackages')
            ->where('userStats.purchasesCount', 0)
            ->where('recentOrders', [])
        );
});

test('authenticated customer with laboratory purchases sees recent orders on /home', function () {
    [$user, $customer] = createVerifiedCustomer();

    LaboratoryPurchase::create([
        'customer_id' => $customer->id,
        'brand' => LaboratoryBrand::SWISSLAB,
        'gda_order_id' => 'ORD-TEST-100',
        'gda_status' => GdaOrderStatus::Confirmed,
        'name' => $user->name,
        'paternal_lastname' => 'Prueba',
        'maternal_lastname' => 'Portal',
        'phone' => '8112345678',
        'phone_country' => 'MX',
        'birth_date' => '1992-05-15',
        'gender' => Gender::MALE,
        'street' => 'Av. Constitución',
        'number' => '100',
        'neighborhood' => 'Centro',
        'state' => 'Nuevo León',
        'city' => 'Monterrey',
        'zipcode' => '64000',
        'total_cents' => 89000,
        'status' => 'completed',
        'results' => 'results/sample.pdf',
    ]);

    $this->actingAs($user)
        ->get('/home')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Home')
            ->where('userStats.purchasesCount', 1)
            ->has('recentOrders', 1)
            ->where('recentOrders.0.hasResults', true)
            ->where('latestReadyResult.folio', 'ORD-TEST-100')
        );
});
