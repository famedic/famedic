<?php

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Administrator;
use App\Models\Permission;
use App\Models\User;
use App\Models\Api\V1\AkubicaUatFixtureManifest;
use App\Models\ApiConsumerTokenBinding;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use App\Models\MedicalServiceCartItem;
use Symfony\Component\Process\Process;

function custodyWindow2ConfigureIdentities(string $namespace = AkubicaUatFixtureContract::NAMESPACE): void
{
    $configKey = $namespace === AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE
        ? 'akubica_uat.independent_identities'
        : 'akubica_uat.identities';

    foreach (['primary', 'foreign', 'disposable', 'membership_none', 'membership_regular', 'membership_institutional', 'membership_expired'] as $index => $role) {
        config()->set("{$configKey}.{$role}", [
            'email' => 'custody-window2-'.$role.'@synthetic.example.invalid',
            'phone' => (string) (8410000001 + $index),
            'country' => 'MX',
        ]);
    }
}

test('real custody helper reads and revokes all window aliases in isolated mysql', function () {
    custodyWindow2ConfigureIdentities();
    $namespace = 'akubica-uat-batch2-a4-v1';
    $operator = User::factory()->create();
    $administrator = Administrator::create(['user_id' => $operator->id]);
    $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
    config()->set('akubica_uat.operator_id', $operator->id);
    Artisan::call('akubica:uat-access', ['--reset' => true, '--namespace' => $namespace, '--scenario' => 'functional-window-2', '--confirm' => $namespace]);
    Storage::disk('local')->deleteDirectory($namespace);
    Artisan::call('akubica:uat-fixtures', ['--reset' => true, '--confirm' => $namespace, '--namespace' => $namespace]);
    Storage::disk('local')->delete(array_map(
        fn (string $path): string => AkubicaUatFixtureContract::storagePath($path, $namespace),
        AkubicaUatFixtureContract::STORAGE_DOCUMENTS,
    ));
    Artisan::call('akubica:uat-fixtures', ['--apply' => true, '--confirm' => $namespace, '--namespace' => $namespace]);

    Artisan::call('akubica:uat-access', ['--apply' => true, '--namespace' => $namespace, '--scenario' => 'functional-window-2', '--confirm' => $namespace]);
    expect(Artisan::output())->toContain('"status":"ok"');
    $state = json_decode(Storage::disk('local')->get(AkubicaUatFixtureContract::storagePath('access-state.json', $namespace)), true, 512, JSON_THROW_ON_ERROR);
    $tokenIds = array_merge(array_values($state['token_ids']), array_values($state['scenario_token_ids']));
    expect(count($tokenIds))->toBe(10);

    $aliases = ['machine_native', 'machine_leo', 'native_membership_regular', 'native_membership_none', 'native_b18', 'native_primary', 'leo_membership_none', 'leo_primary', 'leo_foreign'];
    $childEnv = array_filter([
        'APP_ENV' => getenv('APP_ENV') ?: 'testing',
        'APP_KEY' => config('app.key') ?: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
        'HOME' => '/tmp',
        'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
        'DB_CONNECTION' => getenv('DB_CONNECTION') ?: 'mysql',
        'DB_HOST' => 'mysql',
        'DB_PORT' => '3306',
        'DB_DATABASE' => 'famedic_rc2_it0061_window2_testing',
        'DB_USERNAME' => 'famedic_rc2_test',
        'DB_PASSWORD' => 'famedic_rc2_test_pw',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ], static fn ($value): bool => $value !== false && $value !== null);
    $read = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private', '--no-ansi'], base_path(), $childEnv);
    $read->setInput(json_encode(['action' => 'read', 'namespace' => $namespace, 'scenario' => 'functional-window-2', 'aliases' => $aliases], JSON_THROW_ON_ERROR));
    $read->run();
    expect($read->getExitCode(), 'helper stdout/stderr: '.trim($read->getOutput().' '.$read->getErrorOutput()))->toBe(0);
    expect($read->getErrorOutput())->not->toContain('synthetic');
    $secrets = json_decode(trim($read->getOutput()), true, 512, JSON_THROW_ON_ERROR);
    expect(array_keys($secrets))->toBe($aliases);
    foreach ($secrets as $secret) expect($secret)->toBeString()->not->toBe('');

    $primary = User::query()->findOrFail($state['user_ids']['primary']);
    expect((int) $primary->customer->user_id)->toBe((int) $primary->id);
    $primaryToken = PersonalAccessToken::query()->findOrFail($state['token_ids']['native_primary']);
    expect($primaryToken->tokenable_id)->toBe($primary->id)
        ->and($primaryToken->abilities)->toContain('api:operation:api:v1:orders:results')
        ->and($primaryToken->expires_at)->not->toBeNull();

    $ownersOnly = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private', '--no-ansi'], base_path(), $childEnv);
    $ownersOnly->setInput(json_encode(['action' => 'read', 'namespace' => $namespace, 'scenario' => 'functional-window-2', 'aliases' => ['leo_primary', 'leo_foreign']], JSON_THROW_ON_ERROR));
    $ownersOnly->run();
    expect($ownersOnly->getExitCode(), 'owners-only helper exit')->toBe(0);
    $ownerSecrets = json_decode(trim($ownersOnly->getOutput()), true, 512, JSON_THROW_ON_ERROR);
    expect(array_keys($ownerSecrets))->toBe(['leo_primary', 'leo_foreign']);
    expect($ownerSecrets['leo_primary'])->toBe($secrets['leo_primary']);
    expect($ownerSecrets['leo_foreign'])->toBe($secrets['leo_foreign']);

    $invalid = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--no-ansi'], base_path(), $childEnv);
    $invalid->setInput(json_encode(['action' => 'read', 'namespace' => $namespace, 'scenario' => 'functional-window-2', 'aliases' => ['legacy_alias']], JSON_THROW_ON_ERROR));
    $invalid->run();
    expect($invalid->getExitCode())->not->toBe(0)->and($invalid->getOutput())->not->toContain($secrets['machine_native']);

    $revoke = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--no-ansi'], base_path(), $childEnv);
    $revoke->setInput(json_encode(['action' => 'revoke', 'namespace' => $namespace, 'scenario' => 'functional-window-2', 'aliases' => $aliases], JSON_THROW_ON_ERROR));
    $revoke->run();
    expect($revoke->getExitCode())->toBe(0)->and($revoke->getOutput())->toContain('"revoked"');
    expect(PersonalAccessToken::query()->whereIn('id', $tokenIds)->count())->toBe(0);

    Artisan::call('akubica:uat-access', ['--reset' => true, '--namespace' => $namespace, '--scenario' => 'functional-window-2', '--confirm' => $namespace]);
    expect(AkubicaUatFixtureManifest::query()->where('namespace', $namespace)->where('status', 'active')->exists())->toBeTrue();
    Artisan::call('akubica:uat-fixtures', ['--reset' => true, '--confirm' => $namespace, '--namespace' => $namespace]);
});

test('real custody helper supports the dedicated membership scenario and rejects foreign scope', function () {
    custodyWindow2ConfigureIdentities();
    $namespace = 'akubica-uat-batch2-a4-v1';
    $scenario = 'functional-window-2-memberships';
    Storage::disk('local')->deleteDirectory($namespace);
    $this->artisan('akubica:uat-fixtures', [
        '--apply' => true,
        '--confirm' => $namespace,
        '--namespace' => $namespace,
    ])->assertSuccessful();
    $initialPatCount = PersonalAccessToken::query()->count();
    expect(AkubicaUatFixtureManifest::query()->where('namespace', $namespace)->where('status', 'active')->exists())->toBeTrue();

    $operator = User::factory()->create();
    $administrator = Administrator::create(['user_id' => $operator->id]);
    $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
    config()->set('akubica_uat.operator_id', $operator->id);

    // Recover stale local state from either supported scenario without
    // adopting it: the state itself supplies the scenario selector.
    $statePath = AkubicaUatFixtureContract::storagePath('access-state.json', $namespace);
    if (Storage::disk('local')->exists($statePath)) {
        $existing = json_decode((string) Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR);
        $existingScenario = $existing['scenario'] ?? '';
        if (is_string($existingScenario) && $existingScenario !== '') {
            app(App\Services\Api\V1\Uat\AkubicaUatAccessProvisioner::class)->reset($namespace, $operator, $existingScenario);
        }
    }

    $aliases = [
        'machine_native',
        'machine_leo',
        'native_membership_none',
        'native_membership_regular',
        'native_membership_institutional',
        'bearer_sponsored',
        'native_membership_expired',
    ];
    $childEnv = array_filter([
        'APP_ENV' => getenv('APP_ENV') ?: 'testing',
        'APP_KEY' => env('APP_KEY') ?: config('app.key') ?: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
        'HOME' => '/tmp',
        'PATH' => '/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin',
        'DB_CONNECTION' => getenv('DB_CONNECTION') ?: 'mysql',
        'DB_HOST' => 'mysql',
        'DB_PORT' => '3306',
        'DB_DATABASE' => getenv('FAMEDIC_RC2_TEST_DATABASE') ?: 'famedic_rc2_it0061_window2_testing',
        'DB_USERNAME' => getenv('FAMEDIC_RC2_TEST_USERNAME') ?: 'famedic_rc2_test',
        'DB_PASSWORD' => getenv('FAMEDIC_RC2_TEST_PASSWORD') ?: 'famedic_rc2_test_pw',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
    ], static fn ($value): bool => $value !== false && $value !== null);

    try {
        $this->artisan('akubica:uat-access', [
            '--apply' => true,
            '--namespace' => $namespace,
            '--scenario' => $scenario,
            '--confirm' => $namespace,
        ])->assertSuccessful();

        $read = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private', '--no-ansi'], base_path(), $childEnv);
        $read->setInput(json_encode(['action' => 'read', 'scenario' => $scenario, 'aliases' => $aliases], JSON_THROW_ON_ERROR));
        $read->run();
        expect($read->getExitCode())->toBe(0);
        $secrets = json_decode(trim($read->getOutput()), true, 512, JSON_THROW_ON_ERROR);
        expect(array_keys($secrets))->toBe($aliases);
        $state = json_decode(Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR);
        $institutional = User::query()->findOrFail((int) $state['user_ids']['membership_institutional']);
        $beforeSponsoredCart = MedicalServiceCartItem::query()
            ->whereHas('cart', fn ($query) => $query->where('customer_id', $institutional->customer_id))
            ->count();
        $sponsored = $this->withHeaders([
            'Authorization' => 'Bearer '.$secrets['bearer_sponsored'],
            'X-Synthetic-Machine-Credential' => $secrets['machine_leo'],
            'Accept' => 'application/json',
            'Idempotency-Key' => 'b15-private-custody-20261202',
        ])->postJson('/api/v1/cart/items', [
            'service_line' => 'medical_services',
            'item_type' => 'membership',
            'membership_plan_code' => 'basic_annual',
            'quantity' => 1,
        ]);
        $sponsored->assertStatus(409)->assertJsonPath('error.code', 'SPONSORED_MEMBERSHIP_ACTIVE');
        expect(MedicalServiceCartItem::query()
            ->whereHas('cart', fn ($query) => $query->where('customer_id', $institutional->customer_id))
            ->count())->toBe($beforeSponsoredCart);

        $expectedMemberships = [
            'membership_none' => ['status' => 'none', 'source' => null, 'purchase_eligible' => true, 'ineligibility_reason' => null, 'plan_code' => null],
            'membership_regular' => ['status' => 'active', 'source' => 'individual', 'purchase_eligible' => false, 'ineligibility_reason' => 'membership_already_active', 'plan_code' => 'basic_annual'],
            'membership_institutional' => ['status' => 'active', 'source' => 'sponsored', 'purchase_eligible' => false, 'ineligibility_reason' => 'sponsored_membership_active', 'plan_code' => null],
            'membership_expired' => ['status' => 'expired', 'source' => 'individual', 'purchase_eligible' => true, 'ineligibility_reason' => null, 'plan_code' => 'basic_annual'],
        ];
        foreach ($expectedMemberships as $role => $expected) {
            $response = $this->withHeaders([
                'Authorization' => 'Bearer '.$secrets['native_'.$role],
                'X-Synthetic-Machine-Credential' => $secrets['machine_native'],
                'Accept' => 'application/json',
            ])->getJson('/api/v1/memberships/status');
            $response->assertOk()
                ->assertJsonPath('data.status', $expected['status'])
                ->assertJsonPath('data.source', $expected['source'])
                ->assertJsonPath('data.purchase_eligible', $expected['purchase_eligible'])
                ->assertJsonPath('data.ineligibility_reason', $expected['ineligibility_reason'])
                ->assertJsonPath('data.plan_code', $expected['plan_code']);
            if (in_array($role, ['membership_regular', 'membership_institutional', 'membership_expired'], true)) {
                expect($response->json('data.expires_at'))->not->toBeNull();
            }
        }

        $foreign = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private', '--no-ansi'], base_path(), $childEnv);
        $foreign->setInput(json_encode(['action' => 'read', 'scenario' => 'functional-window-2', 'aliases' => ['native_membership_none']], JSON_THROW_ON_ERROR));
        $foreign->run();
        expect($foreign->getExitCode())->not->toBe(0);

        $foreignAlias = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private', '--no-ansi'], base_path(), $childEnv);
        $foreignAlias->setInput(json_encode(['action' => 'read', 'scenario' => $scenario, 'aliases' => ['leo_membership_none']], JSON_THROW_ON_ERROR));
        $foreignAlias->run();
        expect($foreignAlias->getExitCode())->not->toBe(0);

        $ownersOnMemberships = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private', '--no-ansi'], base_path(), $childEnv);
        $ownersOnMemberships->setInput(json_encode(['action' => 'read', 'scenario' => $scenario, 'aliases' => ['leo_primary', 'leo_foreign']], JSON_THROW_ON_ERROR));
        $ownersOnMemberships->run();
        expect($ownersOnMemberships->getExitCode())->not->toBe(0);
        expect($ownersOnMemberships->getOutput())->toContain('ALIAS_NOT_ALLOWED');

        $revoke = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--no-ansi'], base_path(), $childEnv);
        $revoke->setInput(json_encode(['action' => 'revoke', 'scenario' => $scenario, 'aliases' => $aliases], JSON_THROW_ON_ERROR));
        $revoke->run();
        expect($revoke->getExitCode())->toBe(0)->and($revoke->getOutput())->toContain('"revoked"');
        $revokedTokenIds = array_merge(array_values($state['token_ids']), array_values($state['scenario_token_ids']));
        expect(PersonalAccessToken::query()->whereIn('id', $revokedTokenIds)->count())->toBe(0);
    } finally {
        $resetResult = app(App\Services\Api\V1\Uat\AkubicaUatAccessProvisioner::class)->reset($namespace, $operator, $scenario);
        expect($resetResult['status'] ?? null)->toBeIn(['ok', 'empty']);
        $this->artisan('akubica:uat-fixtures', [
            '--reset' => true,
            '--confirm' => $namespace,
            '--namespace' => $namespace,
        ])->assertSuccessful();
        expect(PersonalAccessToken::query()->count())->toBe($initialPatCount)
            ->and(Storage::disk('local')->exists($statePath))->toBeFalse()
            ->and(json_decode((string) Storage::disk('local')->get(AkubicaUatFixtureContract::storagePath('access-inventory.json', $namespace)), true)['status'] ?? null)->toBe('completed');
    }
});

test('independent B04/B05/B21r scenario is namespace-scoped and revocable', function () {
    $namespace = AkubicaUatFixtureContract::INDEPENDENT_NAMESPACE;
    $scenario = 'functional-window-2-independent';
    custodyWindow2ConfigureIdentities($namespace);
    Storage::disk('local')->deleteDirectory($namespace);
    $this->artisan('akubica:uat-fixtures', [
        '--apply' => true,
        '--confirm' => $namespace,
        '--namespace' => $namespace,
    ])->assertSuccessful();

    $operator = User::factory()->create();
    $administrator = Administrator::create(['user_id' => $operator->id]);
    $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
    config()->set('akubica_uat.operator_id', $operator->id);

    try {
        $this->artisan('akubica:uat-access', [
            '--apply' => true,
            '--namespace' => $namespace,
            '--scenario' => $scenario,
            '--confirm' => $namespace,
        ])->assertSuccessful();

        $state = json_decode(Storage::disk('local')->get(AkubicaUatFixtureContract::storagePath('access-state.json', $namespace)), true, 512, JSON_THROW_ON_ERROR);
        expect($state['namespace'])->toBe($namespace)
            ->and($state['scenario'])->toBe($scenario)
            ->and($state['scenario_token_ids'])->not->toBeEmpty()
            ->and(array_keys($state['encrypted_secrets']))->toContain('machine_native')
            ->and(array_keys($state['scenario_encrypted_secrets']))->toContain('native_membership_regular', 'native_membership_none');

        $none = new Process([PHP_BINARY, base_path('artisan'), 'functional-window2:custody', '--private', '--no-ansi'], base_path(), [
            'APP_ENV' => 'testing',
            'APP_KEY' => config('app.key') ?: 'base64:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA=',
            'DB_CONNECTION' => getenv('DB_CONNECTION') ?: 'mysql',
            'DB_HOST' => getenv('DB_HOST') ?: 'mysql',
            'DB_PORT' => getenv('DB_PORT') ?: '3306',
            'DB_DATABASE' => config('database.connections.mysql.database') ?: 'famedic_rc2_it0061_window2_testing',
            'DB_USERNAME' => config('database.connections.mysql.username') ?: 'famedic_rc2_test',
            'DB_PASSWORD' => config('database.connections.mysql.password') ?: 'famedic_rc2_test_pw',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ]);
        $none->setInput(json_encode([
            'action' => 'read',
            'scenario' => $scenario,
            'namespace' => $namespace,
            'aliases' => ['native_membership_none'],
        ], JSON_THROW_ON_ERROR));
        $none->run();
        expect($none->getExitCode())->toBe(0)
            ->and(json_decode($none->getOutput(), true))->toHaveKey('native_membership_none');

        $state = json_decode(Storage::disk('local')->get(AkubicaUatFixtureContract::storagePath('access-state.json', $namespace)), true, 512, JSON_THROW_ON_ERROR);
        $noneBinding = ApiConsumerTokenBinding::query()->findOrFail($state['scenario_binding_ids']['native_membership_none']);
        expect($noneBinding->capabilities)
            ->toContain('cart:membership:write', 'cart:laboratory:write')
            ->not->toContain('cart:write');
    } finally {
        app(App\Services\Api\V1\Uat\AkubicaUatAccessProvisioner::class)->reset($namespace, $operator, $scenario);
        $this->artisan('akubica:uat-fixtures', [
            '--reset' => true,
            '--confirm' => $namespace,
            '--namespace' => $namespace,
        ])->assertSuccessful();
    }
});
