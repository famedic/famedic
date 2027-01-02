<?php

use App\Enums\LaboratoryBrand;
use App\Models\CityCoverageWaitlist;
use App\Models\LaboratoryTest;
use App\Models\User;
use Database\Seeders\LabPackagesSeeder;
use Inertia\Testing\AssertableInertia as Assert;

test('home page shares city context and featured packages', function () {
    $this->seed(LabPackagesSeeder::class);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->has('cityContext.cities', 5)
            ->has('cityPackages')
        );
});

test('city preference endpoint sets cookie and persists preferred city when logged in', function () {
    $user = User::factory()->create(['state' => null, 'preferred_city' => null]);

    $response = $this->actingAs($user)
        ->postJson('/ubicacion/ciudad', ['city' => 'monterrey']);

    $response->assertOk()
        ->assertJsonPath('selectedCity', 'monterrey')
        ->assertCookie('famedic_city', 'monterrey');

    expect($user->fresh()->preferred_city)->toBe('monterrey')
        ->and($user->fresh()->state)->toBeNull();

    $clearResponse = $this->actingAs($user)
        ->postJson('/ubicacion/ciudad', ['city' => null]);

    $clearResponse->assertOk()
        ->assertJsonPath('selectedCity', null)
        ->assertCookie('famedic_city', 'none');
});

test('packages page renders catalog with and without a selected city', function () {
    $this->seed(LabPackagesSeeder::class);

    // Without city
    $this->get('/paquetes')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Packages/Index')
            ->where('activeCity', null)
            ->where('uncoveredCity', null)
            ->has('packages', 40)
            ->has('packageGroups', 8)
        );

    // With CDMX selected (olab, azteca, jenner => 3 * 8 = 24 packages)
    $this->get('/paquetes?ciudad=cdmx')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Packages/Index')
            ->where('activeCity.slug', 'cdmx')
            ->where('uncoveredCity', null)
            ->has('packages', 24)
            ->has('packageGroups', 8)
        );
});

test('packages page shows empty state for uncovered city and waitlist stores email', function () {
    $this->get('/paquetes?ciudad=Guadalajara')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Packages/Index')
            ->where('uncoveredCity', 'Guadalajara')
            ->has('packages', 0)
            ->has('nearestCities', 2)
        );

    $this->postJson('/ubicacion/lista-espera', [
        'email' => 'paciente@example.com',
        'city_name' => 'Guadalajara',
    ])->assertOk()->assertJsonPath('ok', true);

    expect(CityCoverageWaitlist::where('email', 'paciente@example.com')->where('city_name', 'Guadalajara')->count())->toBe(1);

    // Idempotent duplicate submission
    $this->postJson('/ubicacion/lista-espera', [
        'email' => 'paciente@example.com',
        'city_name' => 'Guadalajara',
    ])->assertOk();

    expect(CityCoverageWaitlist::where('email', 'paciente@example.com')->where('city_name', 'Guadalajara')->count())->toBe(1);
});

test('lab packages seeder is idempotent and seeds all five partner brands', function () {
    $this->seed(LabPackagesSeeder::class);
    $firstCount = LaboratoryTest::where('is_featured_package', true)->count();

    $this->seed(LabPackagesSeeder::class);
    $secondCount = LaboratoryTest::where('is_featured_package', true)->count();

    expect($firstCount)->toBe(40)
        ->and($secondCount)->toBe(40);

    foreach (LaboratoryBrand::cases() as $brand) {
        expect(LaboratoryTest::where('brand', $brand->value)->where('is_featured_package', true)->count())
            ->toBe(8);
    }
});

test('branch selection filters strictly by selected city and picks nearest branch when coordinates are provided', function () {
    $this->seed(LabPackagesSeeder::class);

    \Illuminate\Support\Facades\DB::table('laboratory_stores')->insert([
        [
            'brand' => 'swisslab',
            'name' => 'ACAPULCO',
            'state' => 'NUEVO LEON',
            'address' => 'Blvd. Acapulco, Guadalupe, NL',
            'latitude' => 25.7225768,
            'longitude' => -100.2022399,
            'weekly_hours' => 'Lun-Vie 7:00-15:00',
            'saturday_hours' => 'Sab 7:00-13:00',
            'sunday_hours' => 'Cerrado',
            'google_maps_url' => 'https://maps.google.com',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'brand' => 'swisslab',
            'name' => 'OBISPADO',
            'state' => 'Nuevo León',
            'address' => 'Hidalgo, Centro, Obispado, Monterrey, NL',
            'latitude' => 25.6760,
            'longitude' => -100.3380,
            'weekly_hours' => 'Lun-Vie 7:00-15:00',
            'saturday_hours' => 'Sab 7:00-13:00',
            'sunday_hours' => 'Cerrado',
            'google_maps_url' => 'https://maps.google.com',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'brand' => 'swisslab',
            'name' => 'APODACA',
            'state' => 'NUEVO LEON',
            'address' => 'Centro, Apodaca, NL',
            'latitude' => 25.7780771,
            'longitude' => -100.1881510,
            'weekly_hours' => 'Lun-Vie 7:00-15:00',
            'saturday_hours' => 'Sab 7:00-13:00',
            'sunday_hours' => 'Cerrado',
            'google_maps_url' => 'https://maps.google.com',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ],
        [
            'brand' => 'olab',
            'name' => 'ROMA',
            'state' => 'CIUDAD DE MEXICO',
            'address' => 'Colima, Roma, CDMX',
            'latitude' => 19.4190,
            'longitude' => -99.1620,
            'weekly_hours' => 'Lun-Vie 7:00-15:00',
            'saturday_hours' => 'Sab 7:00-13:00',
            'sunday_hours' => 'Cerrado',
            'google_maps_url' => 'https://maps.google.com',
            'is_active' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ],
    ]);

    $this->get('/paquetes?ciudad=monterrey')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeCity.slug', 'monterrey')
            ->where('activeCity.storeCount', 3)
            ->where('packages.0.storeCount', 3)
            ->where('packages.0.sampleBranch', 'Obispado')
        );

    $this->get('/paquetes?ciudad=monterrey&lat=25.7800&lng=-100.1850')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('packages.0.sampleBranch', 'Apodaca')
        );

    $this->get('/paquetes?ciudad=monterrey&lat=19.4326&lng=-99.1332')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('packages.0.sampleBranch', fn ($b) => in_array($b, ['Obispado', 'Acapulco', 'Apodaca'], true))
        );
});
