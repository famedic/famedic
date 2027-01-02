<?php

use App\Enums\Gender;
use App\Models\Customer;
use App\Models\RegularAccount;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('account page renders for a verified customer with the member shell', function () {
    $user = User::factory()->create([
        'name' => 'Paciente',
        'paternal_lastname' => 'Prueba',
        'maternal_lastname' => 'Cuenta',
        'phone' => '8112345678',
        'phone_country' => 'MX',
        'birth_date' => '1992-05-15',
        'gender' => Gender::MALE,
        'email_verified_at' => now(),
        'phone_verified_at' => now(),
        'documentation_accepted_at' => now(),
    ]);
    $account = RegularAccount::create();
    Customer::factory()->for($user)->create([
        'customerable_type' => RegularAccount::class,
        'customerable_id' => $account->id,
    ]);

    $this->actingAs($user)
        ->get('/user')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Account')
            ->has('homeShell.header')
            ->has('homeShell.footer')
            ->where('mustVerifyEmail', false)
            ->where('mustVerifyPhone', false)
            ->has('accountOverview.addresses')
            ->has('genders')
        );
});

test('guests visiting the account page are redirected to login', function () {
    $this->get('/user')->assertRedirect('/login');
});
