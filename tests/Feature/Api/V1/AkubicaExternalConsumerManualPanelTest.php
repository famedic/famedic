<?php

namespace Tests\Feature\Api\V1;

use App\Models\Administrator;
use App\Models\ApiConsumerCredential;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\Permission;
use App\Models\User;
use App\Contracts\Api\V1\Auth\BackendCredentialSource;
use App\Enums\Gender;
use App\Enums\LaboratoryBrand;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AkubicaExternalConsumerManualPanelTest extends TestCase
{
    use RefreshDatabase;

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
    public function authorized_operator_gets_one_nocache_manual_response_and_duplicate_is_blocked(): void
    {
        $operator = User::factory()->create();
        $administrator = Administrator::create(['user_id' => $operator->id]);
        $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
        $qaUser = User::factory()->withRegularCustomer()->create();
        $qaToken = $qaUser->createToken('qa-user', [self::PRODUCTS], now()->addHour());
        $pat = $qaToken->accessToken;
        $payload = ['qa_user_id' => $qaUser->id, 'qa_pat_id' => $pat->id, 'approval_ref' => 'QA_MANUAL_01', 'expires_at' => Carbon::now()->addMinutes(30)->toIso8601String()];

        $first = $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.store'), $payload);
        $first->assertOk()->assertJsonPath('status', 'ok')->assertJsonStructure(['credential', 'metadata' => ['credential_id']]);
        self::assertStringContainsString('no-store', (string) $first->headers->get('Cache-Control'));
        self::assertNotEmpty($first->json('credential'));
        self::assertNotNull(ApiConsumerCredential::firstOrFail()->manual_revealed_at);

        $active = $this->withoutMiddleware()->actingAs($operator)->getJson(route('admin.akubica.external-consumer.index'));
        $active->assertOk()->assertJsonPath('active.id', $first->json('metadata.credential_id'));

        $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.store'), $payload)
            ->assertStatus(422)->assertJsonPath('error_code', 'EXTERNAL_CONSUMER_ALREADY_ACTIVE');
    }

    #[Test]
    public function operator_can_revoke_the_manual_credential_without_revealing_it_again(): void
    {
        $operator = User::factory()->create();
        $administrator = Administrator::create(['user_id' => $operator->id]);
        $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
        $qaUser = User::factory()->withRegularCustomer()->create();
        $qaToken = $qaUser->createToken('qa-user', [self::PRODUCTS], now()->addHour());
        $pat = $qaToken->accessToken;
        $payload = ['qa_user_id' => $qaUser->id, 'qa_pat_id' => $pat->id, 'approval_ref' => 'QA_MANUAL_02', 'expires_at' => Carbon::now()->addMinutes(30)->toIso8601String()];
        $response = $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.store'), $payload);
        $credentialId = $response->json('metadata.credential_id');

        $reloaded = $this->withoutMiddleware()->actingAs($operator)->getJson(route('admin.akubica.external-consumer.index'));
        $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.revoke', $reloaded->json('active.id')), ['approval_ref' => $payload['approval_ref']])
            ->assertOk()->assertJsonPath('action', 'revoked');
        self::assertFalse(ApiConsumerCredential::findOrFail($credentialId)->fresh()->enabled);
        self::assertNotNull(ApiConsumerCredential::findOrFail($credentialId)->fresh()->revoked_at);

        $machine = $response->json('credential');
        $order = $this->order($qaUser);
        $this->withoutMiddleware()->getJson("/api/v1/orders/{$order->id}/products", [
            'Authorization' => 'Bearer '.$qaToken->plainTextToken,
            'X-Consumer-Credential' => $machine,
        ])->assertForbidden();

        $secondQaToken = $qaUser->createToken('qa-user-reissue', [self::PRODUCTS], now()->addHour());
        $secondPat = $secondQaToken->accessToken;
        $second = $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.store'), [
            ...$payload,
            'qa_pat_id' => $secondPat->id,
            'approval_ref' => 'QA_MANUAL_03',
        ]);
        $second->assertOk()->assertJsonPath('status', 'ok');
        self::assertNotSame($credentialId, $second->json('metadata.credential_id'));
        self::assertNotSame($machine, $second->json('credential'));

        $secondCredentialId = $second->json('metadata.credential_id');
        $secondPat->delete();
        $reloadedAfterPatDelete = $this->withoutMiddleware()->actingAs($operator)->getJson(route('admin.akubica.external-consumer.index'));
        $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.revoke', $reloadedAfterPatDelete->json('active.id')), ['approval_ref' => 'QA_MANUAL_03'])
            ->assertOk()->assertJsonPath('action', 'revoked');
        self::assertNotNull(ApiConsumerCredential::findOrFail($secondCredentialId)->fresh()->revoked_at);
    }

    #[Test]
    public function operator_without_the_dedicated_permission_cannot_use_the_panel(): void
    {
        $operator = User::factory()->create();
        $this->withoutMiddleware()->actingAs($operator)->get(route('admin.akubica.external-consumer.index'))->assertForbidden();
    }

    private function order(User $user): LaboratoryPurchase
    {
        $order = LaboratoryPurchase::query()->create([
            'customer_id' => $user->customer->id, 'brand' => LaboratoryBrand::OLAB, 'gda_order_id' => 'QA-'.bin2hex(random_bytes(5)),
            'gda_consecutivo' => random_int(100000, 999999), 'name' => 'QA', 'paternal_lastname' => 'Sintético', 'maternal_lastname' => 'Prueba',
            'phone' => '8181234567', 'phone_country' => 'MX', 'birth_date' => '1990-01-01', 'gender' => Gender::MALE,
            'street' => 'QA', 'number' => '1', 'neighborhood' => 'QA', 'state' => 'NL', 'city' => 'Monterrey', 'zipcode' => '64000', 'total_cents' => 35000,
        ]);
        $test = \App\Models\LaboratoryTest::factory()->create(['brand' => LaboratoryBrand::OLAB]);
        LaboratoryPurchaseItem::query()->create(['laboratory_purchase_id' => $order->id, 'gda_id' => $test->gda_id, 'laboratory_test_id' => $test->id, 'name' => 'Prueba sintética', 'indications' => 'QA', 'price_cents' => 35000]);
        return $order;
    }
}
