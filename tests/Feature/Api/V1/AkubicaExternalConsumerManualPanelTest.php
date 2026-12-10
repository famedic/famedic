<?php

namespace Tests\Feature\Api\V1;

use App\Models\Administrator;
use App\Models\ApiConsumerCredential;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\LaboratoryTest;
use App\Models\Permission;
use App\Models\User;
use App\Enums\Gender;
use App\Enums\LaboratoryBrand;
use App\Data\Api\V1\Uat\AkubicaUatFixtureContract;
use App\Contracts\Api\V1\Auth\BackendCredentialSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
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

        $duplicate = $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.store'), $payload);
        $duplicate->assertStatus(422)->assertJsonPath('error_code', 'EXTERNAL_CONSUMER_ALREADY_ACTIVE');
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
        $this->actingAs($operator)->withoutMiddleware('password.confirm')->postJson(route('admin.akubica.external-consumer.revoke', $reloaded->json('active.id')), ['approval_ref' => $payload['approval_ref']])
            ->assertOk()->assertJsonPath('action', 'revoked');
        self::assertNotNull($pat->fresh(), 'A PAT supplied through the existing panel flow must survive credential revocation.');
        self::assertFalse(ApiConsumerCredential::findOrFail($credentialId)->fresh()->enabled);
        self::assertNotNull(ApiConsumerCredential::findOrFail($credentialId)->fresh()->revoked_at);

        $machine = $response->json('credential');
        $machineRequest = Request::create('/api/v1/orders/0/products', 'GET');
        $machineRequest->headers->set('X-Consumer-Credential', $machine);
        self::assertNull(app(\App\Services\Api\V1\Auth\RegisteredMachinePatBackendAuthenticator::class)->authenticate($machineRequest));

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
        $this->actingAs($operator)->withoutMiddleware('password.confirm')->postJson(route('admin.akubica.external-consumer.revoke', $reloadedAfterPatDelete->json('active.id')), ['approval_ref' => 'QA_MANUAL_03'])
            ->assertOk()->assertJsonPath('action', 'revoked');
        self::assertNotNull(ApiConsumerCredential::findOrFail($secondCredentialId)->fresh()->revoked_at);
    }

    #[Test]
    public function operator_without_the_dedicated_permission_cannot_use_the_panel(): void
    {
        $operator = User::factory()->create();
        $this->withoutMiddleware()->actingAs($operator)->get(route('admin.akubica.external-consumer.index'))->assertForbidden();
    }

    #[Test]
    public function bootstrap_issues_bound_pat_and_machine_credential_then_revocation_rejects_access(): void
    {
        Storage::fake('local');
        $operator = User::factory()->create();
        $administrator = Administrator::create(['user_id' => $operator->id]);
        $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
        $qaUser = User::factory()->withRegularCustomer()->create();
        $order = LaboratoryPurchase::query()->create([
            'customer_id' => $qaUser->customer->id,
            'brand' => LaboratoryBrand::OLAB,
            'gda_order_id' => 'AKUBICA-QA-BRAYAN-EXTERNAL-V1-OWN',
            'name' => 'QA', 'paternal_lastname' => 'Synthetic', 'maternal_lastname' => 'External',
            'phone' => '8181234567', 'phone_country' => 'MX', 'birth_date' => '1990-01-01', 'gender' => Gender::MALE,
            'street' => 'QA', 'number' => '1', 'neighborhood' => 'QA', 'state' => 'NL', 'city' => 'Monterrey', 'zipcode' => '64000', 'total_cents' => 0,
        ]);
        $test = LaboratoryTest::factory()->create(['brand' => LaboratoryBrand::OLAB]);
        LaboratoryPurchaseItem::query()->create([
            'laboratory_purchase_id' => $order->id, 'gda_id' => $test->gda_id, 'laboratory_test_id' => $test->id,
            'name' => 'QA product', 'indications' => 'QA', 'price_cents' => 0,
        ]);
        Storage::disk('local')->put(AkubicaUatFixtureContract::storagePath('brayan-external-state.json', AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE), json_encode([
            'namespace' => AkubicaUatFixtureContract::BRAYAN_EXTERNAL_NAMESPACE,
            'approval_ref' => 'QA_BOOTSTRAP_01',
            'ids' => ['user' => $qaUser->id, 'regular_account' => $qaUser->customer->customerable_id, 'customer' => $qaUser->customer->id, 'order' => $order->id],
            'order_key' => $order->gda_order_id,
        ], JSON_THROW_ON_ERROR));

        $payload = ['qa_user_id' => $qaUser->id, 'approval_ref' => 'QA_BOOTSTRAP_01', 'expires_at' => Carbon::now()->addMinutes(30)->toIso8601String()];
        $request = Request::create('/admin/akubica/external-consumer/bootstrap', 'POST', $payload);
        $request->setUserResolver(fn () => $operator);
        $response = app(\App\Http\Controllers\Admin\AkubicaExternalConsumerController::class)->bootstrap($request, app(\App\Services\Api\V1\Auth\AkubicaExternalConsumerProvisioner::class));
        self::assertSame(200, $response->getStatusCode(), $response->getContent());
        $body = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('ok', $body['status']);
        self::assertArrayHasKey('qa_pat', $body);
        self::assertArrayHasKey('credential', $body);
        self::assertArrayHasKey('qa_pat_id', $body['metadata']);
        self::assertNotEmpty($body['qa_pat']);
        self::assertNotEmpty($body['credential']);

        $pat = \Laravel\Sanctum\PersonalAccessToken::findOrFail($body['metadata']['qa_pat_id']);
        self::assertSame([self::PRODUCTS], $pat->abilities);
        self::assertNotNull($pat->expires_at);
        $credential = ApiConsumerCredential::findOrFail($body['metadata']['credential_id']);
        $machinePat = \Laravel\Sanctum\PersonalAccessToken::findOrFail($credential->personal_access_token_id);
        self::assertSame($pat->expires_at->getTimestamp(), $machinePat->expires_at->getTimestamp());
        $headers = ['Authorization' => 'Bearer '.$body['qa_pat'], 'X-Consumer-Credential' => $body['credential']];
        $this->getJson("/api/v1/orders/{$order->id}/products", $headers)->assertOk();

        $credentialId = $body['metadata']['credential_id'];
        $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.revoke', $credentialId), ['approval_ref' => $payload['approval_ref']])->assertOk();
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/orders/{$order->id}/products", $headers)->assertUnauthorized();
        self::assertNotNull(ApiConsumerCredential::findOrFail($credentialId)->fresh()->revoked_at);

        $secondRequest = Request::create('/admin/akubica/external-consumer/bootstrap', 'POST', $payload);
        $secondRequest->setUserResolver(fn () => $operator);
        $secondResponse = app(\App\Http\Controllers\Admin\AkubicaExternalConsumerController::class)->bootstrap($secondRequest, app(\App\Services\Api\V1\Auth\AkubicaExternalConsumerProvisioner::class));
        self::assertSame(200, $secondResponse->getStatusCode());
        $secondBody = json_decode($secondResponse->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertNotSame($body['metadata']['qa_pat_id'], $secondBody['metadata']['qa_pat_id']);
        $secondCredentialId = $secondBody['metadata']['credential_id'];
        $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.revoke', $secondCredentialId), ['approval_ref' => $payload['approval_ref']])->assertOk();
        self::assertNull(\Laravel\Sanctum\PersonalAccessToken::find($secondBody['metadata']['qa_pat_id']));
    }

}
