<?php

namespace Tests\Feature\Console;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Customer;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\LaboratoryTest;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

final class MaterializeAkubicaBrayanExternalFixtureCommandTest extends TestCase
{
    use RefreshDatabase;

    private const NAMESPACE = AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE;
    private const APPROVAL = 'QA-AKUBICA-BRAYAN-EXTERNAL-20261210';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('scout.driver', 'null');
        config()->set('akubica_uat.brayan_external_identity', [
            'email' => 'brayan-external-qa@example.test',
            'phone' => '5512345678',
            'country' => 'MX',
        ]);
        Storage::fake('local');
        Storage::disk('local')->delete(AkubicaUatFixtureContract::storagePath('brayan-external-state.json', self::NAMESPACE));
    }

    public function test_dry_run_apply_and_reset_are_namespace_scoped(): void
    {
        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--dry-run' => true,
        ])->expectsOutputToContain('"safe_to_apply":true')->assertSuccessful();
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

    public function test_product_line_is_idempotent_and_product_reset_preserves_fixture_and_pat(): void
    {
        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--apply' => true,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ])->assertSuccessful();
        $statePath = AkubicaUatFixtureContract::storagePath('brayan-external-state.json', self::NAMESPACE);
        $state = json_decode(Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR);
        $pat = User::findOrFail($state['ids']['user'])->createToken('existing-qa-pat', ['orders:products'])->accessToken;
        $test = LaboratoryTest::factory()->create(['brand' => 'olab', 'gda_id' => 'QA-OLAB-'.uniqid()]);

        $args = [
            '--namespace' => self::NAMESPACE,
            '--apply' => true,
            '--with-product' => true,
            '--product-test-id' => $test->id,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ];
        $this->artisan('akubica:qa-brayan-external-fixture', $args)->assertSuccessful()->expectsOutputToContain('"action":"product-apply"');
        $firstItemId = (int) LaboratoryPurchaseItem::query()->where('laboratory_purchase_id', $state['ids']['order'])->value('id');
        self::assertCount(1, LaboratoryPurchase::findOrFail($state['ids']['order'])->laboratoryPurchaseItems);
        $this->artisan('akubica:qa-brayan-external-fixture', $args)->assertSuccessful();
        self::assertSame(1, LaboratoryPurchaseItem::query()->where('laboratory_purchase_id', $state['ids']['order'])->count());
        self::assertCount(1, LaboratoryPurchase::findOrFail($state['ids']['order'])->laboratoryPurchaseItems);
        self::assertSame($firstItemId, (int) LaboratoryPurchaseItem::query()->where('laboratory_purchase_id', $state['ids']['order'])->value('id'));
        self::assertSame($test->id, (int) LaboratoryPurchaseItem::query()->whereKey($firstItemId)->value('laboratory_test_id'));

        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--reset-product' => true,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ])->assertSuccessful()->expectsOutputToContain('"action":"reset-product"');
        self::assertDatabaseMissing('laboratory_purchase_items', ['id' => $firstItemId]);
        self::assertCount(0, LaboratoryPurchase::findOrFail($state['ids']['order'])->laboratoryPurchaseItems);
        $stateAfterReset = json_decode(Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('item', $stateAfterReset['ids']);
        self::assertDatabaseHas('users', ['id' => $state['ids']['user']]);
        self::assertDatabaseHas('customers', ['id' => $state['ids']['customer']]);
        self::assertDatabaseHas('laboratory_purchases', ['id' => $state['ids']['order']]);
        self::assertNotNull(PersonalAccessToken::find($pat->id));
    }

    public function test_invalid_product_id_does_not_change_recorded_fixture(): void
    {
        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--apply' => true,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ])->assertSuccessful();
        $statePath = AkubicaUatFixtureContract::storagePath('brayan-external-state.json', self::NAMESPACE);
        $state = json_decode(Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR);

        $this->artisan('akubica:qa-brayan-external-fixture', [
            '--namespace' => self::NAMESPACE,
            '--apply' => true,
            '--with-product' => true,
            '--product-test-id' => 999999999,
            '--confirm' => self::NAMESPACE,
            '--approval-ref' => self::APPROVAL,
        ])->assertFailed()->expectsOutputToContain('BRAYAN_EXTERNAL_PRODUCT_TEST_INVALID');

        self::assertSame($state, json_decode(Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR));
        self::assertSame(0, LaboratoryPurchaseItem::query()->where('laboratory_purchase_id', $state['ids']['order'])->count());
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
