<?php

namespace Tests\Feature\Api\V1;

use App\Contracts\Api\V1\Auth\BackendCredentialSource;
use App\Contracts\Api\V1\Auth\ConsumerCredentialCustodian;
use App\Enums\Gender;
use App\Enums\LaboratoryBrand;
use App\Models\Administrator;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\Permission;
use App\Models\User;
use App\Services\Api\V1\Auth\AkubicaExternalConsumerProvisioner;
use App\Services\Api\V1\Auth\ConsumerRegistryWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\Api\V1\Identity\SyntheticConsumerRegistryFixture;
use Tests\TestCase;

final class AkubicaExternalConsumerQaTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    private const PRODUCTS = 'api:operation:api:v1:orders:products';

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('scout.driver', 'null');
        $this->app->bind(BackendCredentialSource::class, fn () => new class implements BackendCredentialSource {
            public function credentialFor(Request $request): ?string
            {
                return $request->header('X-Consumer-Credential');
            }
        });
    }

    #[Test]
    public function provisioner_registers_akubica_binds_the_qa_user_and_never_emits_the_secret(): void
    {
        $operator = User::factory()->create();
        $administrator = Administrator::create(['user_id' => $operator->id]);
        $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
        $qaUser = User::factory()->withRegularCustomer()->create();
        $qaPat = $qaUser->createToken('qa-user', [self::PRODUCTS], now()->addHour())->accessToken;
        $custodian = new class implements ConsumerCredentialCustodian {
            public array $captured = [];

            public function store(string $consumerKey, string $plaintext, array $metadata): void
            {
                $this->captured = ['key' => $consumerKey, 'metadata' => $metadata, 'length' => strlen($plaintext)];
            }
        };
        $this->app->instance(ConsumerCredentialCustodian::class, $custodian);

        $result = app(AkubicaExternalConsumerProvisioner::class)->provision($operator, $qaUser, $qaPat, 'QA_EXT_AKUBICA_01', Carbon::now()->addMinutes(30));

        $consumer = \App\Models\ApiConsumer::findOrFail($result['consumer_id']);
        self::assertSame(ConsumerRegistryWriter::AKUBICA_KIND, $consumer->kind);
        self::assertSame([self::PRODUCTS], $consumer->capabilities);
        self::assertSame('akubica:qa:external', $custodian->captured['key']);
        self::assertGreaterThan(20, $custodian->captured['length']);
        self::assertArrayNotHasKey('plaintext', $result);
    }

    #[Test]
    public function custody_failure_rolls_back_and_retry_does_not_duplicate_active_credentials(): void
    {
        $operator = User::factory()->create();
        $administrator = Administrator::create(['user_id' => $operator->id]);
        $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
        $qaUser = User::factory()->withRegularCustomer()->create();
        $qaPat = $qaUser->createToken('qa-user', [self::PRODUCTS], now()->addHour())->accessToken;
        $this->app->instance(ConsumerCredentialCustodian::class, new class implements ConsumerCredentialCustodian {
            public function store(string $consumerKey, string $plaintext, array $metadata): void
            {
                throw new \DomainException('TEST_CUSTODY_FAILURE');
            }
        });

        $failure = null;
        try {
            app(AkubicaExternalConsumerProvisioner::class)->provision($operator, $qaUser, $qaPat, 'QA_EXT_AKUBICA_02', Carbon::now()->addMinutes(30));
        } catch (\DomainException $exception) {
            $failure = $exception;
        } finally {
            self::assertSame(0, \App\Models\ApiConsumer::query()->where('kind', ConsumerRegistryWriter::AKUBICA_KIND)->where('enabled', true)->count());
            self::assertSame(0, \App\Models\ApiConsumerCredential::query()->where('enabled', true)->count());
        }
        self::assertNotNull($failure);
        self::assertSame('TEST_CUSTODY_FAILURE', $failure->getMessage());

        $custodian = new class implements ConsumerCredentialCustodian {
            public function store(string $consumerKey, string $plaintext, array $metadata): void {}
        };
        $this->app->instance(ConsumerCredentialCustodian::class, $custodian);
        $result = app(AkubicaExternalConsumerProvisioner::class)->provision($operator, $qaUser, $qaPat, 'QA_EXT_AKUBICA_03', Carbon::now()->addMinutes(30));
        $duplicate = null;
        try {
            app(AkubicaExternalConsumerProvisioner::class)->provision($operator, $qaUser, $qaPat, 'QA_EXT_AKUBICA_04', Carbon::now()->addMinutes(30));
        } catch (\DomainException $exception) {
            $duplicate = $exception;
        }
        self::assertNotEmpty($result);
        self::assertNotNull($duplicate);
        self::assertSame('EXTERNAL_CONSUMER_ALREADY_ACTIVE', $duplicate->getMessage());
        self::assertSame(1, \App\Models\ApiConsumerCredential::query()->where('enabled', true)->count());
    }

    #[Test]
    public function external_akubica_reads_only_its_own_products_with_bearer_and_consumer_headers(): void
    {
        $user = User::factory()->withRegularCustomer()->create();
        $issued = SyntheticConsumerRegistryFixture::issue($user, ConsumerRegistryWriter::AKUBICA_KIND, [self::PRODUCTS]);
        $order = $this->order($user);
        $test = \App\Models\LaboratoryTest::factory()->create(['brand' => LaboratoryBrand::OLAB]);
        LaboratoryPurchaseItem::query()->create(['laboratory_purchase_id' => $order->id, 'gda_id' => $test->gda_id, 'laboratory_test_id' => $test->id, 'name' => 'Prueba sintética', 'indications' => 'QA', 'price_cents' => 35000]);
        $headers = ['Authorization' => 'Bearer '.$issued['token']->plainTextToken, 'X-Consumer-Credential' => $issued['machine']->plainTextToken];

        $this->getJson("/api/v1/orders/{$order->id}/products", $headers)->assertOk()->assertJsonPath('data.order_id', $order->id);
        $other = User::factory()->withRegularCustomer()->create();
        $otherOrder = $this->order($other);
        $this->getJson("/api/v1/orders/{$otherOrder->id}/products", $headers)->assertNotFound()->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    #[Test]
    public function external_access_rejects_missing_binding_and_expiry_while_legacy_kinds_remain(): void
    {
        $user = User::factory()->withRegularCustomer()->create();
        $issued = SyntheticConsumerRegistryFixture::issue($user, ConsumerRegistryWriter::AKUBICA_KIND, [self::PRODUCTS]);
        $order = $this->order($user);
        $headers = ['Authorization' => 'Bearer '.$issued['token']->plainTextToken, 'X-Consumer-Credential' => $issued['machine']->plainTextToken];
        $unbound = $user->createToken('unbound', [self::PRODUCTS], now()->addHour())->plainTextToken;
        $this->getJson("/api/v1/orders/{$order->id}/products", ['Authorization' => 'Bearer '.$unbound, 'X-Consumer-Credential' => $issued['machine']->plainTextToken])->assertForbidden();
        $issued['credential']->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->getJson("/api/v1/orders/{$order->id}/products", $headers)->assertForbidden();

        $leo = SyntheticConsumerRegistryFixture::issue($user, 'leo', [self::PRODUCTS]);
        $this->getJson("/api/v1/orders/{$order->id}/products", ['Authorization' => 'Bearer '.$leo['token']->plainTextToken, 'X-Consumer-Credential' => $leo['machine']->plainTextToken])->assertOk();
        $native = SyntheticConsumerRegistryFixture::issue($user, 'native', [self::PRODUCTS]);
        $this->getJson("/api/v1/orders/{$order->id}/products", ['Authorization' => 'Bearer '.$native['token']->plainTextToken, 'X-Consumer-Credential' => $native['machine']->plainTextToken])->assertOk();
    }

    private function order(User $user): LaboratoryPurchase
    {
        return LaboratoryPurchase::query()->create([
            'customer_id' => $user->customer->id, 'brand' => LaboratoryBrand::OLAB, 'gda_order_id' => 'QA-'.bin2hex(random_bytes(5)),
            'gda_consecutivo' => random_int(100000, 999999), 'name' => 'QA', 'paternal_lastname' => 'Sintético', 'maternal_lastname' => 'Prueba',
            'phone' => '8181234567', 'phone_country' => 'MX', 'birth_date' => '1990-01-01', 'gender' => Gender::MALE,
            'street' => 'QA', 'number' => '1', 'neighborhood' => 'QA', 'state' => 'NL', 'city' => 'Monterrey', 'zipcode' => '64000', 'total_cents' => 35000,
        ]);
    }
}
