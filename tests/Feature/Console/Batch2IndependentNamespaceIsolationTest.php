<?php

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Api\V1\AkubicaUatFixtureManifest;
use App\Models\LaboratoryTest;
use App\Models\MedicalServiceCart;
use App\Models\User;
use App\Console\Commands\B21rMedicalLineFixtureCommand;
use Illuminate\Database\QueryException;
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
    $b21rApply = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($b21rApply['status'])->toBe('ok')
        ->and($b21rApply['fixture']['cart_created_by_run'] ?? true)->toBeTrue();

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

test('B21r reuses an empty pre-existing cart and restores its baseline', function () {
    $user = User::factory()->withRegularCustomer()->create();
    $cart = MedicalServiceCart::query()->create([
        'customer_id' => $user->customer->id,
        'service_line' => MedicalServiceCart::SERVICE_LINE,
        'status' => MedicalServiceCart::STATUS_ACTIVE,
        'subtotal_cents' => 0,
        'discount_cents' => 0,
        'credit_applied_cents' => 0,
        'total_cents' => 0,
    ]);
    $cartBaseline = $cart->only([
        'id', 'customer_id', 'service_line', 'status', 'subtotal_cents',
        'discount_cents', 'credit_applied_cents', 'total_cents',
    ]);
    $manifest = AkubicaUatFixtureManifest::query()->create([
        'namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        'fixture_version' => AkubicaUatFixtureContract::FIXTURE_VERSION,
        'status' => AkubicaUatFixtureContract::STATUS_ACTIVE,
        'metadata' => ['ids' => ['customers' => ['membership_regular' => $user->customer->id]]],
        'expires_at' => now()->addHour(),
    ]);

    Artisan::call('akubica:b21r-medical-line', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--apply' => true,
        '--confirm' => 'b21r-medical-line-preexisting',
    ]);
    $applied = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($applied['fixture']['cart_id'])->toBe($cart->id)
        ->and($applied['fixture']['cart_created_by_run'])->toBeFalse()
        ->and($manifest->fresh()->metadata['b21r_medical_line']['cart_reused'])->toBeTrue();

    Artisan::call('akubica:b21r-medical-line', [
        '--namespace' => AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE,
        '--reset' => true,
        '--confirm' => 'b21r-medical-line-preexisting',
    ]);
    $reset = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($reset['status'])->toBe('ok')
        ->and($reset['cleanup']['cart_created_by_run'])->toBeFalse()
        ->and(MedicalServiceCart::query()->whereKey($cart->id)->exists())->toBeTrue()
        ->and(MedicalServiceCart::query()->findOrFail($cart->id)->only(array_keys($cartBaseline)))->toBe($cartBaseline)
        ->and($manifest->fresh()->metadata['b21r_medical_line']['status'])->toBe('completed');
});

test('B21r database reset diagnostics expose only sanitized fields', function () {
    $pdoException = new \PDOException('SQL text must not escape');
    $pdoException->errorInfo = ['23000', 1451, 'Cannot delete from table `medical_service_carts`'];
    $exception = new QueryException('mysql', 'select secret from private_table', [], $pdoException);
    $command = app(B21rMedicalLineFixtureCommand::class);
    $method = (new ReflectionClass($command))->getMethod('sanitizedDatabaseDiagnostic');
    $method->setAccessible(true);
    $diagnostic = $method->invoke($command, $exception);

    expect($diagnostic)->toBe([
        'sqlstate' => '23000',
        'driver_code' => 1451,
        'identifier' => 'medical_service_carts',
    ])
        ->and(json_encode($diagnostic))->not->toContain('SQL text must not escape')
        ->and(json_encode($diagnostic))->not->toContain('private_table');
});

