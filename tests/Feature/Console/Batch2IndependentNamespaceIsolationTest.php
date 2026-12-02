<?php

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Api\V1\AkubicaUatFixtureManifest;
use App\Models\LaboratoryTest;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;

test('independent price and B21r fixtures coexist without touching the active B10/B15 manifest', function () {
    $legacyUser = User::factory()->withRegularCustomer()->create();
    $legacy = AkubicaUatFixtureManifest::query()->create([
        'namespace' => AkubicaUatFixtureContract::DEDICATED_NAMESPACE,
        'fixture_version' => AkubicaUatFixtureContract::FIXTURE_VERSION,
        'status' => AkubicaUatFixtureContract::STATUS_ACTIVE,
        'metadata' => ['run_marker' => 'membership-reset-pending', 'ids' => ['customers' => ['membership_regular' => $legacyUser->customer->id]]],
        'expires_at' => now()->addHour(),
    ]);
    $legacyTest = LaboratoryTest::factory()->create([
        'gda_id' => 'RC2-CATALOG-FIX-'.AkubicaUatFixtureContract::DEDICATED_NAMESPACE.'-B04',
    ]);
    $foreignTest = LaboratoryTest::factory()->create(['gda_id' => 'RC2-CATALOG-FIX-foreign-B04']);
    $user = User::factory()->withRegularCustomer()->create();
    $independent = AkubicaUatFixtureManifest::query()->create([
        'namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        'fixture_version' => AkubicaUatFixtureContract::FIXTURE_VERSION,
        'status' => AkubicaUatFixtureContract::STATUS_ACTIVE,
        'metadata' => ['ids' => ['customers' => ['membership_regular' => $user->customer->id]]],
        'expires_at' => now()->addHour(),
    ]);

    Artisan::call('akubica:rc2-catalog-fixtures', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--apply' => true,
        '--confirm' => 'rc2-catalog-fixtures',
    ]);
    expect(Artisan::output())->toContain('"status":"ok"');

    Artisan::call('akubica:rc2-price-fixtures', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--catalog-variants' => true,
        '--apply' => true,
        '--confirm' => 'rc2-price-fixtures',
    ]);
    expect(Artisan::output())->toContain('"status":"ok"')
        ->and(LaboratoryTest::query()->where('gda_id', 'RC2-PRICE-FIX-'.AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE.'-B04')->exists())->toBeTrue();

    Artisan::call('akubica:b21r-medical-line', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--apply' => true,
        '--confirm' => 'b21r-medical-line-preexisting',
    ]);
    expect(Artisan::output())->toContain('"status":"ok"');

    $independentB04 = LaboratoryTest::query()->where('gda_id', 'RC2-CATALOG-FIX-'.AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE.'-B04')->firstOrFail();
    $legacy->refresh();
    $independent->refresh();
    expect($legacy->metadata['run_marker'] ?? null)->toBe('membership-reset-pending')
        ->and(LaboratoryTest::query()->whereKey($legacyTest->id)->exists())->toBeTrue()
        ->and($user->customer->id)->not->toBe($legacyUser->customer->id)
        ->and($independentB04->gda_id)->toContain(AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE);

    Artisan::call('akubica:b21r-medical-line', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--reset' => true,
        '--confirm' => 'b21r-medical-line-preexisting',
    ]);
    expect(Artisan::output())->toContain('"status":"ok"');

    Artisan::call('akubica:rc2-catalog-fixtures', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--cleanup' => true,
        '--confirm' => 'rc2-catalog-fixtures',
    ]);
    expect(Artisan::output())->toContain('"status":"ok"')
        ->and(LaboratoryTest::query()->whereKey($independentB04->id)->exists())->toBeFalse()
        ->and(LaboratoryTest::query()->whereKey($legacyTest->id)->exists())->toBeTrue()
        ->and(LaboratoryTest::query()->whereKey($foreignTest->id)->exists())->toBeTrue()
        ->and($legacy->fresh()->metadata['run_marker'] ?? null)->toBe('membership-reset-pending')
        ->and($independent->fresh()->status)->toBe(AkubicaUatFixtureContract::STATUS_ACTIVE);

    Artisan::call('akubica:rc2-price-fixtures', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--cleanup' => true,
        '--confirm' => 'rc2-price-fixtures',
    ]);
    expect(Artisan::output())->toContain('"status":"ok"')
        ->and(LaboratoryTest::query()->where('gda_id', 'like', 'RC2-PRICE-FIX-'.AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE.'-%')->count())->toBe(0)
        ->and(LaboratoryTest::query()->whereKey($legacyTest->id)->exists())->toBeTrue();
});

test('independent B21r reset rejects an ID outside its ledger', function () {
    $user = User::factory()->withRegularCustomer()->create();
    $manifest = AkubicaUatFixtureManifest::query()->create([
        'namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        'fixture_version' => AkubicaUatFixtureContract::FIXTURE_VERSION,
        'status' => AkubicaUatFixtureContract::STATUS_ACTIVE,
        'metadata' => [
            'ids' => ['customers' => ['membership_regular' => $user->customer->id]],
            'b21r_medical_line' => ['status' => 'active', 'namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE, 'medical_item_id' => 999999, 'cart_id' => 999999, 'customer_id' => $user->customer->id, 'initial_state' => []],
        ],
        'expires_at' => now()->addHour(),
    ]);

    Artisan::call('akubica:b21r-medical-line', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--reset' => true,
        '--confirm' => 'b21r-medical-line-preexisting',
    ]);
    expect(Artisan::output())->toContain('B21R_LEDGER_OWNERSHIP_MISMATCH')
        ->and($manifest->fresh()->status)->toBe(AkubicaUatFixtureContract::STATUS_ACTIVE);
});

