<?php

namespace Tests\Feature\Console;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Customer;
use App\Models\LaboratoryPurchase;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class MaterializeAkubicaBrayanExternalFixtureCommandTest extends TestCase
{
    use RefreshDatabase;

    private const NAMESPACE = AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE;
    private const APPROVAL = 'QA-AKUBICA-BRAYAN-EXTERNAL-20261210';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('akubica_uat.brayan_external_identity', [
            'email' => 'brayan-external-qa@example.test',
            'phone' => '5512345678',
            'country' => 'MX',
        ]);
        Storage::disk('local')->delete(AkubicaUatFixtureContract::storagePath('brayan-external-state.json', self::NAMESPACE));
    }

    public function test_dry_run_apply_and_reset_are_namespace_scoped(): void
    {
        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--dry-run' => true,
        ])->assertSuccessful()->expectsOutputToContain('"safe_to_apply":true');

        $apply = $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--apply' => true,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ])->expectsOutputToContain('"action":"apply"')->assertSuccessful();

        $statePath = AkubicaUatFixtureContract::storagePath('brayan-external-state.json', self::NAMESPACE);
        Storage::disk('local')->assertExists($statePath);
        $state = json_decode(Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR);
        $userId = $state['ids']['user'];
        $customerId = $state['ids']['customer'];
        $orderId = $state['ids']['order'];

        self::assertSame(1, User::query()->whereKey($userId)->count());
        self::assertSame(1, Customer::query()->whereKey($customerId)->count());
        self::assertSame(strtoupper(self::NAMESPACE).'-OWN', LaboratoryPurchase::query()->whereKey($orderId)->value('gda_order_id'));
        self::assertSame($customerId, (int) LaboratoryPurchase::query()->whereKey($orderId)->value('customer_id'));

        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--reset' => true,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ])->assertSuccessful()->expectsOutputToContain('"action":"reset"');

        Storage::disk('local')->assertMissing($statePath);
        self::assertDatabaseMissing('users', ['id' => $userId]);
        self::assertDatabaseMissing('customers', ['id' => $customerId]);
        self::assertDatabaseMissing('laboratory_purchases', ['id' => $orderId]);
    }

    public function test_apply_and_reset_require_approval_reference(): void
    {
        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--apply' => true,
            '--confirm' => self::NAMESPACE,
        ])->assertFailed()->expectsOutputToContain('BRAYAN_EXTERNAL_APPROVAL_REF_REQUIRED');

        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--reset' => true,
            '--confirm' => self::NAMESPACE,
        ])->assertFailed()->expectsOutputToContain('BRAYAN_EXTERNAL_APPROVAL_REF_REQUIRED');
    }

    public function test_failed_ledger_write_returns_error_and_leaves_no_fixture_rows(): void
    {
        $disk = \Mockery::mock(Filesystem::class);
        $disk->shouldReceive('exists')->andReturn(false);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->andReturn($disk);

        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--apply' => true,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ])->assertFailed()->expectsOutputToContain('BRAYAN_EXTERNAL_APPLY_FAILED');

        self::assertDatabaseMissing('users', ['email' => 'brayan-external-qa@example.test']);
        self::assertDatabaseMissing('laboratory_purchases', ['gda_order_id' => strtoupper(self::NAMESPACE).'-OWN']);
    }

    public function test_brayan_namespace_is_rejected_by_generic_materializer(): void
    {
        $this->artisan('akubica:uat-fixtures', [
            '--namespace' => self::NAMESPACE,
            '--dry-run' => true,
        ])->assertFailed()->expectsOutputToContain('UAT_NAMESPACE_NOT_ALLOWED');
    }
}
