<?php

namespace Tests\Feature\Api\V1;

use App\Models\Administrator;
use App\Models\ApiConsumerCredential;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AkubicaExternalConsumerManualPanelTest extends TestCase
{
    use RefreshDatabase;

    private const PRODUCTS = 'api:operation:api:v1:orders:products';

    #[Test]
    public function authorized_operator_gets_one_nocache_manual_response_and_duplicate_is_blocked(): void
    {
        $operator = User::factory()->create();
        $administrator = Administrator::create(['user_id' => $operator->id]);
        $administrator->givePermissionTo(Permission::firstOrCreate(['name' => 'api-consumers.manage', 'guard_name' => 'web']));
        $qaUser = User::factory()->withRegularCustomer()->create();
        $pat = $qaUser->createToken('qa-user', [self::PRODUCTS], now()->addHour())->accessToken;
        $payload = ['qa_user_id' => $qaUser->id, 'qa_pat_id' => $pat->id, 'approval_ref' => 'QA_MANUAL_01', 'expires_at' => Carbon::now()->addMinutes(30)->toIso8601String()];

        $first = $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.store'), $payload);
        $first->assertOk()->assertJsonPath('status', 'ok')->assertJsonStructure(['credential', 'metadata.credential_id']);
        self::assertSame('no-store, no-cache, must-revalidate, max-age=0', $first->headers->get('Cache-Control'));
        self::assertNotEmpty($first->json('credential'));
        self::assertNotNull(ApiConsumerCredential::firstOrFail()->manual_revealed_at);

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
        $pat = $qaUser->createToken('qa-user', [self::PRODUCTS], now()->addHour())->accessToken;
        $payload = ['qa_user_id' => $qaUser->id, 'qa_pat_id' => $pat->id, 'approval_ref' => 'QA_MANUAL_02', 'expires_at' => Carbon::now()->addMinutes(30)->toIso8601String()];
        $response = $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.store'), $payload);
        $credentialId = $response->json('metadata.credential_id');

        $this->withoutMiddleware()->actingAs($operator)->postJson(route('admin.akubica.external-consumer.revoke', $credentialId), ['approval_ref' => $payload['approval_ref']])
            ->assertOk()->assertJsonPath('action', 'revoked');
        self::assertFalse(ApiConsumerCredential::findOrFail($credentialId)->fresh()->enabled);
        self::assertNotNull(ApiConsumerCredential::findOrFail($credentialId)->fresh()->revoked_at);
    }

    #[Test]
    public function operator_without_the_dedicated_permission_cannot_use_the_panel(): void
    {
        $operator = User::factory()->create();
        $this->withoutMiddleware()->actingAs($operator)->get(route('admin.akubica.external-consumer.index'))->assertForbidden();
    }
}
