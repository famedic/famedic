<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

test('guest city selection is stored in the famedic_city cookie', function () {
    $this->postJson('/ubicacion/ciudad', ['city' => 'queretaro'])
        ->assertOk()
        ->assertJsonPath('selectedCity', 'queretaro')
        ->assertCookie('famedic_city', 'queretaro');

    $this->withCookie('famedic_city', 'queretaro')
        ->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('cityContext.selectedCity', 'queretaro'));
});

test('guest cookie city becomes the user preference on login when the user has none', function () {
    $user = User::factory()->create([
        'state' => 'QT',
        'preferred_city' => null,
    ]);

    $this->withCookie('famedic_city', 'monterrey')
        ->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])
        ->assertRedirect();

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->preferred_city)->toBe('monterrey')
        ->and($user->fresh()->state)->toBe('QT');
});

test('saved user preference wins over the guest cookie on login and updates the cookie', function () {
    $user = User::factory()->create([
        'preferred_city' => 'cdmx',
    ]);

    $response = $this->withCookie('famedic_city', 'monterrey')
        ->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

    $response->assertRedirect();
    $response->assertCookie('famedic_city', 'cdmx');
    expect($user->fresh()->preferred_city)->toBe('cdmx');

    $this->actingAs($user)
        ->withCookie('famedic_city', 'monterrey')
        ->get('/')
        ->assertInertia(fn (Assert $page) => $page->where('cityContext.selectedCity', 'cdmx'));
});

test('logged in city change updates preferred_city and does not overwrite residence state', function () {
    $user = User::factory()->create([
        'state' => 'DF',
        'preferred_city' => null,
    ]);

    $this->actingAs($user)
        ->postJson('/ubicacion/ciudad', ['city' => 'chihuahua'])
        ->assertOk()
        ->assertJsonPath('selectedCity', 'chihuahua')
        ->assertCookie('famedic_city', 'chihuahua');

    expect($user->fresh()->preferred_city)->toBe('chihuahua')
        ->and($user->fresh()->state)->toBe('DF');

    $this->actingAs($user)
        ->postJson('/ubicacion/ciudad', ['city' => null])
        ->assertOk()
        ->assertCookie('famedic_city', 'none');

    expect($user->fresh()->preferred_city)->toBeNull()
        ->and($user->fresh()->state)->toBe('DF');
});

test('account page exposes the preferred city setting data', function () {
    $user = User::factory()->create([
        'email_verified_at' => now(),
        'phone_verified_at' => now(),
        'documentation_accepted_at' => now(),
        'preferred_city' => 'queretaro',
    ]);
    $account = \App\Models\RegularAccount::create();
    \App\Models\Customer::factory()->for($user)->create([
        'customerable_type' => \App\Models\RegularAccount::class,
        'customerable_id' => $account->id,
    ]);

    $this->actingAs($user)
        ->get('/user')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Account')
            ->where('cityContext.selectedCity', 'queretaro')
            ->where('auth.user.preferred_city', 'queretaro')
        );
});
