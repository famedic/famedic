<?php

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Exceptions\AkubicaUatFixtureException;
use App\Services\Api\V1\Uat\AkubicaUatFixturePlanner;

test('dedicated namespace is explicitly allowlisted and isolated from v1 storage', function () {
    expect(AkubicaUatFixtureContract::isAllowedNamespace(AkubicaUatFixtureContract::NAMESPACE))->toBeTrue()
        ->and(AkubicaUatFixtureContract::isAllowedNamespace(AkubicaUatFixtureContract::DEDICATED_NAMESPACE))->toBeTrue()
        ->and(AkubicaUatFixtureContract::isAllowedNamespace('akubica-uat-v2'))->toBeFalse()
        ->and(AkubicaUatFixtureContract::storagePath('results/result-ready.pdf'))->toBe('akubica-uat-v1/results/result-ready.pdf')
        ->and(AkubicaUatFixtureContract::storagePath('results/result-ready.pdf', AkubicaUatFixtureContract::DEDICATED_NAMESPACE))
        ->toBe('akubica-uat-batch2-a4-v1/results/result-ready.pdf');
});

test('isolated planner selects dedicated identities and preserves the config error when absent', function () {
    config()->set('akubica_uat.identities.primary', [
        'email' => 'general-occupied@example.invalid', 'phone' => '8110000099', 'country' => 'MX',
    ]);
    config()->set('akubica_uat.isolated_identities', [
        'primary' => ['email' => 'isolated-primary@example.invalid', 'phone' => '8220000001', 'country' => 'MX'],
        'foreign' => ['email' => 'isolated-foreign@example.invalid', 'phone' => '8220000002', 'country' => 'MX'],
        'disposable' => ['email' => 'isolated-disposable@example.invalid', 'phone' => '8220000003', 'country' => 'MX'],
        'membership_none' => ['email' => 'isolated-none@example.invalid', 'phone' => '8220000004', 'country' => 'MX'],
        'membership_regular' => ['email' => 'isolated-regular@example.invalid', 'phone' => '8220000005', 'country' => 'MX'],
        'membership_institutional' => ['email' => 'isolated-institutional@example.invalid', 'phone' => '8220000006', 'country' => 'MX'],
        'membership_expired' => ['email' => 'isolated-expired@example.invalid', 'phone' => '8220000007', 'country' => 'MX'],
    ]);

    $planner = new AkubicaUatFixturePlanner;
    $isolated = $planner->buildPlan('dry-run', true, AkubicaUatFixtureContract::ISOLATED_NAMESPACE);

    expect($isolated->configured)->each->toBe('configured')
        ->and($isolated->identityHashes['primary'])->toBe($planner->identityHash('isolated-primary@example.invalid', '8220000001'))
        ->and($isolated->identityHashes['primary'])->not->toBe($planner->identityHash('general-occupied@example.invalid', '8110000099'));

    config()->set('akubica_uat.isolated_identities', []);
    expect(fn () => $planner->buildPlan('apply', true, AkubicaUatFixtureContract::ISOLATED_NAMESPACE))
        ->toThrow(AkubicaUatFixtureException::class, 'UAT_CONFIG_REQUIRED');
});

test('dedicated planner keeps natural keys and storage paths separate', function () {
    $planner = new AkubicaUatFixturePlanner;
    $legacy = $planner->buildPlan('dry-run', false, AkubicaUatFixtureContract::NAMESPACE);
    $dedicated = $planner->buildPlan('dry-run', false, AkubicaUatFixtureContract::DEDICATED_NAMESPACE);

    expect($legacy->namespace)->toBe(AkubicaUatFixtureContract::NAMESPACE)
        ->and($dedicated->namespace)->toBe(AkubicaUatFixtureContract::DEDICATED_NAMESPACE)
        ->and($legacy->storagePaths)->not->toEqual($dedicated->storagePaths)
        ->and($legacy->storagePaths)->each->toStartWith('akubica-uat-v1/')
        ->and($dedicated->storagePaths)->each->toStartWith('akubica-uat-batch2-a4-v1/');
});
