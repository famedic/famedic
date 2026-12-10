<?php

namespace Tests\Feature\Console;

use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Models\Customer;
use App\Models\LaboratoryPurchase;
use App\Models\User;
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
        ])->assertSuccessful();
        self::assertStringContainsString('"action":"apply"', $apply->output(), $apply->output());

        $statePath = AkubicaUatFixtureContract::storagePath('brayan-external-state.json', self::NAMESPACE);
        Storage::disk('local')->assertExists($statePath);
        $state = json_decode(Storage::disk('local')->get($statePath), true, 512, JSON_THROW_ON_ERROR);
        $userId = $state['ids']['user'];
        $customerId = $state['ids']['customer'];
        $orderId = $state['ids']['order'];

        self::assertSame(1, User::query()->whereKey($userId)->count());
        self::assertSame(1, Customer::query()->whereKey($customerId)->count());
        self::assertSame(self::NAMESPACE.'-OWN', LaboratoryPurchase::query()->whereKey($orderId)->value('gda_order_id'));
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
}
