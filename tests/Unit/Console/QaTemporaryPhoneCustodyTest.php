<?php

use App\Models\Customer;
use App\Models\User;
use App\Services\Api\V1\Uat\TemporaryPhoneCustodyService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Carbon;

uses(Illuminate\Foundation\Testing\DatabaseTransactions::class);


function phoneCustodyTarget(): User
{
    $user = User::factory()->create([
        'id' => TemporaryPhoneCustodyService::USER_ID,
        'phone' => '5511110001',
        'phone_country' => 'MX',
        'phone_verified_at' => now()->subDay(),
    ]);
    Customer::factory()->withRegularAccount()->create([
        'id' => TemporaryPhoneCustodyService::CUSTOMER_ID,
        'user_id' => TemporaryPhoneCustodyService::USER_ID,
        'medical_attention_identifier' => 'QA-13611',
    ]);

    return $user->fresh();
}

function phoneCustodyClearState(): void
{
    Storage::disk('local')->delete(
        App\Data\Api\V1\Uat\AkubicaUatFixtureContract::storagePath(
            'phone-custody-state.json',
            TemporaryPhoneCustodyService::NAMESPACE,
        )
    );
}

function phoneCustodyExpected(string $release = '84290049', string $sha = '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa'): void
{
    config()->set('akubica_uat.phone_custody.expected_release', $release);
    config()->set('akubica_uat.phone_custody.expected_sha', $sha);
    config()->set('akubica_uat.phone_custody.release_metadata_path', null);
    config()->set('akubica_uat.phone_custody.temporary_phone', '5511112470');
}

beforeEach(function () {
    phoneCustodyClearState();
    config()->set('api_v1.audit.enabled', false);
    config()->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
    phoneCustodyExpected();
});

afterEach(fn () => phoneCustodyClearState());

test('preflight identifies the approved suffix and rejects a conflicting owner', function () {
    phoneCustodyTarget();
    $conflict = User::factory()->create([
        'phone' => '5511112470',
        'phone_country' => 'MX',
        'phone_verified_at' => now(),
    ]);

    $result = app(TemporaryPhoneCustodyService::class)->preflight(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );
    expect($result['can_apply'])->toBeFalse()
        ->and($result['conflicting_user_ids'])->toContain($conflict->id);
});

test('apply leaves the temporary phone unverified and restore is exact and idempotent', function () {
    $user = phoneCustodyTarget();
    app(TemporaryPhoneCustodyService::class)->apply(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );

    $temporary = $user->fresh();
    expect($temporary->phone->formatNational())->toBe('55 1111 2470')
        ->and($temporary->phone_verified_at)->toBeNull();

    app(TemporaryPhoneCustodyService::class)->restore('LEO-QA-LOCAL');
    $restored = $user->fresh();
    expect($restored->phone->formatNational())->toBe('55 1111 0001')
        ->and($restored->phone_verified_at)->not->toBeNull();

    expect(fn () => app(TemporaryPhoneCustodyService::class)->restore('LEO-QA-LOCAL'))
        ->toThrow(RuntimeException::class, 'CUSTODY_NOT_ACTIVE');
});

test('restore refuses to overwrite a later unrelated phone change', function () {
    $user = phoneCustodyTarget();
    app(TemporaryPhoneCustodyService::class)->apply(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );

    $user->forceFill(['phone' => '5511113333', 'phone_country' => 'MX'])->save();
    expect(fn () => app(TemporaryPhoneCustodyService::class)->restore('LEO-QA-LOCAL'))
        ->toThrow(RuntimeException::class, 'RESTORE_CONFLICT');
    expect($user->fresh()->phone->formatNational())->toBe('55 1111 3333');
});

test('restore succeeds after the approved temporary phone is verified', function () {
    $user = phoneCustodyTarget();
    $originalVerifiedAt = User::query()->whereKey(TemporaryPhoneCustodyService::USER_ID)->value('phone_verified_at');
    app(TemporaryPhoneCustodyService::class)->apply(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );

    $user->forceFill(['phone_verified_at' => now()])->save();

    expect(app(TemporaryPhoneCustodyService::class)->restore('LEO-QA-LOCAL')['status'])
        ->toBe('restored')
        ->and($user->fresh()->phone->formatNational())->toBe('55 1111 0001')
        ->and(User::query()->whereKey(TemporaryPhoneCustodyService::USER_ID)->value('phone_verified_at'))->toBe($originalVerifiedAt);
});

test('restore uses the ledger temporary fingerprint after the configured destination changes', function () {
    $user = phoneCustodyTarget();
    app(TemporaryPhoneCustodyService::class)->apply(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );

    config()->set('akubica_uat.phone_custody.temporary_phone', '5511119999');
    $user->forceFill(['phone_verified_at' => now()])->save();

    expect(app(TemporaryPhoneCustodyService::class)->restore('LEO-QA-LOCAL')['status'])
        ->toBe('restored');
});

test('restore conflicts when the current phone matches a changed configured destination', function () {
    $user = phoneCustodyTarget();
    app(TemporaryPhoneCustodyService::class)->apply(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );

    config()->set('akubica_uat.phone_custody.temporary_phone', '5511119999');
    $user->forceFill(['phone' => '5511119999', 'phone_country' => 'MX', 'phone_verified_at' => null])->save();

    expect(fn () => app(TemporaryPhoneCustodyService::class)->restore('LEO-QA-LOCAL'))
        ->toThrow(RuntimeException::class, 'RESTORE_CONFLICT');
});

test('expired window remains recoverable through the encrypted ledger', function () {
    $user = phoneCustodyTarget();
    app(TemporaryPhoneCustodyService::class)->apply(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa', 1,
    );

    Carbon::setTestNow(now()->addMinutes(2));
    expect(app(TemporaryPhoneCustodyService::class)->restore('LEO-QA-LOCAL')['status'])
        ->toBe('restored');
    Carbon::setTestNow();
    expect($user->fresh()->phone->formatNational())->toBe('55 1111 0001');
});

test('cleanup can recover a prepared ledger after the session is lost', function () {
    $user = phoneCustodyTarget();
    $service = app(TemporaryPhoneCustodyService::class);
    $service->apply(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );

    $state = $service->state();
    $state['status'] = 'preparing';
    Storage::disk('local')->put(
        App\Data\Api\V1\Uat\AkubicaUatFixtureContract::storagePath(
            'phone-custody-state.json', TemporaryPhoneCustodyService::NAMESPACE,
        ),
        json_encode($state, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
    );

    expect($service->restore('LEO-QA-LOCAL')['status'])->toBe('restored')
        ->and($user->fresh()->phone->formatNational())->toBe('55 1111 0001');
});

test('rejects a target whose customer relationship is not the approved one', function () {
    $user = User::factory()->create([
        'id' => TemporaryPhoneCustodyService::USER_ID,
        'phone' => '5511110001',
        'phone_country' => 'MX',
    ]);
    $other = User::factory()->create();
    Customer::factory()->withRegularAccount()->create([
        'id' => TemporaryPhoneCustodyService::CUSTOMER_ID,
        'user_id' => $other->id,
    ]);

    expect(fn () => app(TemporaryPhoneCustodyService::class)->preflight(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    ))->toThrow(RuntimeException::class, 'TARGET_OWNERSHIP_MISMATCH');
});

test('restore rejects an ownership change after apply and leaves the ledger recoverable', function () {
    $user = phoneCustodyTarget();
    $service = app(TemporaryPhoneCustodyService::class);
    $service->apply(
        '5511112470', 'LEO-QA-OWNERSHIP', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );
    $other = User::factory()->create();
    Customer::query()->whereKey(TemporaryPhoneCustodyService::CUSTOMER_ID)->update(['user_id' => $other->id]);

    expect(fn () => $service->restore('LEO-QA-OWNERSHIP'))
        ->toThrow(RuntimeException::class, 'TARGET_OWNERSHIP_MISMATCH');
    expect($user->fresh()->phone->formatNational())->toBe('55 1111 2470')
        ->and($service->state()['status'])->toBe('active');
});

test('restore is QA-only and can recover a ledger created by an earlier release', function () {
    $user = phoneCustodyTarget();
    $service = app(TemporaryPhoneCustodyService::class);
    $service->apply(
        '5511112470', 'LEO-QA-ROTATE', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );
    phoneCustodyExpected('84293643', '01d6e550236235c72ad437eb1e3464522f0abc23');

    app()->detectEnvironment(fn () => 'local');
    expect(fn () => $service->restore('LEO-QA-ROTATE'))
        ->toThrow(RuntimeException::class, 'QA_ONLY');
    app()->detectEnvironment(fn () => 'testing');

    expect($service->restore('LEO-QA-ROTATE')['status'])->toBe('restored')
        ->and($user->fresh()->phone->formatNational())->toBe('55 1111 0001');
});

test('scope, release, ownership and authorization are fail closed', function () {
    phoneCustodyTarget();
    expect(fn () => app(TemporaryPhoneCustodyService::class)->preflight(
        '5511112470', '', '84290049', 'd3ce015e855db98f58362268b5ccf959bad52f8a',
    ))->toThrow(RuntimeException::class, 'AUTHORIZATION_REF_REQUIRED');
});

test('rejects every non-staging, non-test environment before reading or writing', function () {
    app()->detectEnvironment(fn () => 'local');

    expect(fn () => app(TemporaryPhoneCustodyService::class)->preflight(
        '5511112470', 'LEO-QA-LOCAL', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    ))->toThrow(RuntimeException::class, 'QA_ONLY');
});

test('uses a new operator-controlled release and SHA without changing the custody flow', function () {
    $user = phoneCustodyTarget();
    phoneCustodyExpected('84293643', '01d6e550236235c72ad437eb1e3464522f0abc23');
    $service = app(TemporaryPhoneCustodyService::class);

    expect($service->preflight(
        '5511112470', 'LEO-QA-NEW', '84293643',
        '01d6e550236235c72ad437eb1e3464522f0abc23',
    )['can_apply'])->toBeTrue();

    $service->apply(
        '5511112470', 'LEO-QA-NEW', '84293643',
        '01d6e550236235c72ad437eb1e3464522f0abc23',
    );
    expect($service->state()['sha'])->toBe('01d6e550236235c72ad437eb1e3464522f0abc23')
        ->and($user->fresh()->phone_verified_at)->toBeNull();
});

test('preflight and apply use the configured destination and restore the exact original', function () {
    $user = phoneCustodyTarget();
    config()->set('akubica_uat.phone_custody.temporary_phone', '5511112478');
    $service = app(TemporaryPhoneCustodyService::class);

    expect($service->preflight(
        '5511112478', 'LEO-QA-PHONE', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    )['can_apply'])->toBeTrue();
    expect(fn () => $service->preflight(
        '5511112470', 'LEO-QA-PHONE', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    ))->toThrow(RuntimeException::class, 'TEMPORARY_PHONE_MISMATCH');

    $service->apply(
        '5511112478', 'LEO-QA-PHONE', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );
    expect($user->fresh()->phone_verified_at)->toBeNull();

    $service->restore('LEO-QA-PHONE');
    expect($user->fresh()->phone->formatNational())->toBe('55 1111 0001')
        ->and($user->fresh()->phone_verified_at)->not->toBeNull();
});

test('blocks apply when the configured destination is absent before writing', function () {
    $user = phoneCustodyTarget();
    config()->set('akubica_uat.phone_custody.temporary_phone', null);
    $service = app(TemporaryPhoneCustodyService::class);

    expect(fn () => $service->apply(
        '5511112478', 'LEO-QA-PHONE', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    ))->toThrow(RuntimeException::class, 'TEMPORARY_PHONE_NOT_CONFIGURED');
    expect($service->state())->toBeNull()
        ->and($user->fresh()->phone->formatNational())->toBe('55 1111 0001');
});

test('reads the expected identity from an operator-controlled QA manifest', function () {
    phoneCustodyTarget();
    $path = storage_path('framework/testing/phone-custody-release.json');
    File::ensureDirectoryExists(dirname($path));
    File::put($path, json_encode([
        'release' => '84293643',
        'sha' => '01d6e550236235c72ad437eb1e3464522f0abc23',
    ], JSON_THROW_ON_ERROR));
    config()->set('akubica_uat.phone_custody.expected_release', null);
    config()->set('akubica_uat.phone_custody.expected_sha', null);
    config()->set('akubica_uat.phone_custody.release_metadata_path', $path);

    try {
        expect(app(TemporaryPhoneCustodyService::class)->preflight(
            '5511112470', 'LEO-QA-MANIFEST', '84293643',
            '01d6e550236235c72ad437eb1e3464522f0abc23',
        )['can_apply'])->toBeTrue();
    } finally {
        File::delete($path);
    }
});

test('blocks apply when expected identity is absent or differs before writing', function () {
    $user = phoneCustodyTarget();
    $service = app(TemporaryPhoneCustodyService::class);
    config()->set('akubica_uat.phone_custody.expected_release', null);
    config()->set('akubica_uat.phone_custody.expected_sha', null);
    config()->set('akubica_uat.phone_custody.release_metadata_path', null);

    expect(fn () => $service->apply(
        '5511112470', 'LEO-QA-NEW', '84293643',
        '01d6e550236235c72ad437eb1e3464522f0abc23',
    ))->toThrow(RuntimeException::class, 'RELEASE_SHA_MISMATCH');
    expect($service->state())->toBeNull()
        ->and($user->fresh()->phone->formatNational())->toBe('55 1111 0001');

    phoneCustodyExpected('84293643', '01d6e550236235c72ad437eb1e3464522f0abc23');
    expect(fn () => $service->apply(
        '5511112470', 'LEO-QA-NEW', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2a',
    ))->toThrow(RuntimeException::class, 'RELEASE_SHA_MISMATCH');
    expect($service->state())->toBeNull()
        ->and($user->fresh()->phone->formatNational())->toBe('55 1111 0001');
});

test('restores a pending custody after the expected release changes', function () {
    $user = phoneCustodyTarget();
    $service = app(TemporaryPhoneCustodyService::class);
    $service->apply(
        '5511112470', 'LEO-QA-ROTATE', '84290049',
        '61ac96cf0f8c8060e4eae8f31577d3b72b0c2afa',
    );
    phoneCustodyExpected('84293643', '01d6e550236235c72ad437eb1e3464522f0abc23');

    expect($service->restore('LEO-QA-ROTATE')['status'])->toBe('restored')
        ->and($user->fresh()->phone->formatNational())->toBe('55 1111 0001');
});
