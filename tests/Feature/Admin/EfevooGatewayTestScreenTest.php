<?php

use App\Contracts\EfevooPayGateway;
use App\Models\Efevoo3dsSession;
use App\Models\EfevooToken;
use App\Models\EfevooTransaction;
use App\Models\PaymentGateway;
use App\Models\User;
use App\Support\AdminEfevooTestSupport;
use App\Support\PaymentGatewayAvailability;
use Spatie\Permission\Models\Permission;

function efevooTestAdmin(bool $allowed = true): User
{
    Permission::findOrCreate('payment-gateways.manage', 'web');

    $user = User::factory()->withCompleteProfile()->withAdministrator()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ]);

    if ($allowed) {
        $user->administrator->givePermissionTo('payment-gateways.manage');
    }

    return $user->fresh(['administrator', 'customer']);
}

function disableEfevooForAdminTests(): void
{
    PaymentGateway::query()->updateOrCreate(
        ['slug' => PaymentGateway::EFEVOOPAY],
        [
            'name' => 'EfevooPay',
            'description' => 'Pasarela de tarjetas',
            'is_enabled' => false,
            'maintenance_message' => 'Mantenimiento público',
        ]
    );

    PaymentGatewayAvailability::flush();
}

function bindFakeAdminEfevooGateway(): object
{
    $fake = new class implements EfevooPayGateway
    {
        public array $calls = [];

        public function chargeCard(array $data): array
        {
            $this->calls[] = ['chargeCard', $data];

            if (! PaymentGatewayAvailability::efevooPayEnabled()) {
                return PaymentGatewayAvailability::efevooPayUnavailableResult();
            }

            return [
                'success' => true,
                'transaction_id' => 908877,
                'authorization_code' => 'AUTH-TEST',
            ];
        }

        public function tokenizeCard(array $cardData, int $customerId): array
        {
            $this->calls[] = ['tokenizeCard', $customerId, substr((string) $cardData['card_number'], -4)];

            if (! PaymentGatewayAvailability::efevooPayEnabled()) {
                return PaymentGatewayAvailability::efevooPayUnavailableResult();
            }

            $token = EfevooToken::query()->create([
                'customer_id' => $customerId,
                'card_token' => 'live_tok_test_'.$customerId,
                'client_token' => 'live_clt_test_'.$customerId,
                'card_last_four' => substr((string) $cardData['card_number'], -4),
                'card_expiration' => $cardData['expiration'],
                'card_holder' => $cardData['card_holder'] ?? 'Admin Test',
                'alias' => $cardData['alias'] ?? 'prueba',
                'environment' => 'production',
                'is_active' => true,
            ]);

            return [
                'success' => true,
                'token_id' => $token->id,
            ];
        }

        public function initiate3DS(array $cardData, int $customerId): array
        {
            $this->calls[] = ['initiate3DS', $customerId];

            $session = Efevoo3dsSession::query()->create([
                'customer_id' => $customerId,
                'card_last_four' => substr((string) $cardData['card_number'], -4),
                'amount' => $cardData['amount'],
                'status' => 'redirect_required',
                'order_id' => 'ADM-3DS-'.$customerId,
                'url_3dsecure' => 'https://example.test/3ds',
                'token_3dsecure' => 'challenge-token',
            ]);

            return [
                'success' => true,
                'session_id' => $session->id,
                'url_3dsecure' => $session->url_3dsecure,
                'token_3dsecure' => $session->token_3dsecure,
            ];
        }

        public function complete3DS(Efevoo3dsSession $session, array $cardData): array
        {
            $this->calls[] = ['complete3DS', $session->id];

            $token = EfevooToken::query()->create([
                'customer_id' => $session->customer_id,
                'card_token' => 'live_tok_3ds_'.$session->id,
                'client_token' => 'live_clt_3ds_'.$session->id,
                'card_last_four' => $session->card_last_four,
                'card_expiration' => $cardData['expiration'],
                'card_holder' => $cardData['card_holder'] ?? 'Admin Test',
                'alias' => $cardData['alias'] ?? 'prueba-3ds',
                'environment' => 'production',
                'is_active' => true,
            ]);

            $session->update([
                'status' => 'completed',
                'efevoo_token_id' => $token->id,
                'completed_at' => now(),
            ]);

            return [
                'success' => true,
                'message' => '3DS completado correctamente',
            ];
        }

        public function healthCheck(): array
        {
            $this->calls[] = ['healthCheck'];

            return [
                'status' => 'online',
                'timestamp' => now()->toISOString(),
            ];
        }

        public function getTestCards(): array
        {
            return [];
        }

        public function refundTransaction(int $transactionId): array
        {
            $this->calls[] = ['refundTransaction', $transactionId];

            return [
                'success' => true,
                'message' => 'Reembolso aprobado',
            ];
        }
    };

    app()->instance(AdminEfevooTestSupport::GATEWAY_BINDING, $fake);

    return $fake;
}

it('lets an authorized admin open the efevoo test screen', function () {
    $admin = efevooTestAdmin();

    $this->actingAs($admin)
        ->get(route('admin.payment-gateways.test'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/PaymentGateways/Test')
            ->where('status.test_gateway', 'live')
            ->where('customer.id', $admin->customer->id)
            ->where('customerMissing', false)
            ->has('tokens')
        );
});

it('forbids admins without the payment gateway permission from the test screen', function () {
    $this->actingAs(efevooTestAdmin(false))
        ->get(route('admin.payment-gateways.test'))
        ->assertForbidden();
});

it('tokenizes a card from the admin test screen while the public gateway is in maintenance', function () {
    disableEfevooForAdminTests();
    $fake = bindFakeAdminEfevooGateway();
    $admin = efevooTestAdmin();

    $this->actingAs($admin)
        ->post(route('admin.payment-gateways.test.tokenize'), [
            'customer_id' => $admin->customer->id,
            'card_number' => '4111111111111111',
            'exp_month' => '12',
            'exp_year' => '30',
            'cvv' => '123',
            'card_holder' => 'Admin Prueba',
            'alias' => 'prueba-admin',
            'amount' => 1.50,
            'confirm_real_operation' => '1',
        ])
        ->assertRedirect(route('admin.payment-gateways.test'));

    expect(PaymentGatewayAvailability::efevooPayPubliclyEnabled())->toBeFalse()
        ->and(EfevooToken::query()->where('customer_id', $admin->customer->id)->where('card_last_four', '1111')->exists())->toBeTrue()
        ->and($fake->calls[0][0])->toBe('tokenizeCard');
});

it('charges a tokenized card from the admin test screen and stores a refundable test transaction', function () {
    disableEfevooForAdminTests();
    bindFakeAdminEfevooGateway();
    $admin = efevooTestAdmin();

    $token = EfevooToken::query()->create([
        'customer_id' => $admin->customer->id,
        'card_token' => 'live_tok_charge',
        'client_token' => 'live_clt_charge',
        'card_last_four' => '4242',
        'card_expiration' => '1230',
        'card_holder' => 'Admin Prueba',
        'alias' => 'cobro-prueba',
        'environment' => 'production',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.payment-gateways.test.charge'), [
            'customer_id' => $admin->customer->id,
            'token_id' => $token->id,
            'amount' => 1.50,
            'confirm_real_charge' => '1',
        ])
        ->assertRedirect(route('admin.payment-gateways.test'));

    $transaction = EfevooTransaction::query()->where('efevoo_token_id', $token->id)->first();

    expect($transaction)->not->toBeNull()
        ->and($transaction->status)->toBe(EfevooTransaction::STATUS_APPROVED)
        ->and($transaction->metadata['admin_test'])->toBeTrue()
        ->and($transaction->transaction_id)->toBe('908877');
});

it('starts the 3ds tokenization flow from the admin test screen', function () {
    bindFakeAdminEfevooGateway();
    $admin = efevooTestAdmin();

    $response = $this->actingAs($admin)
        ->post(route('admin.payment-gateways.test.3ds.start'), [
            'customer_id' => $admin->customer->id,
            'card_number' => '4111111111111111',
            'exp_month' => '12',
            'exp_year' => '30',
            'cvv' => '123',
            'card_holder' => 'Admin Prueba',
            'alias' => 'prueba-3ds',
            'amount' => 1.50,
            'confirm_real_operation' => '1',
        ]);

    $session = Efevoo3dsSession::query()->where('customer_id', $admin->customer->id)->first();

    $response->assertRedirect(route('admin.payment-gateways.test.3ds', [
        'session' => $session->id,
    ]));
});

it('rejects tokenization and charges above 3 mexican pesos', function () {
    bindFakeAdminEfevooGateway();
    $admin = efevooTestAdmin();

    $token = EfevooToken::query()->create([
        'customer_id' => $admin->customer->id,
        'card_token' => 'live_tok_limit',
        'client_token' => 'live_clt_limit',
        'card_last_four' => '4242',
        'card_expiration' => '1230',
        'card_holder' => 'Admin Prueba',
        'alias' => 'limite',
        'environment' => 'production',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.payment-gateways.test'))
        ->post(route('admin.payment-gateways.test.tokenize'), [
            'customer_id' => $admin->customer->id,
            'card_number' => '4111111111111111',
            'exp_month' => '12',
            'exp_year' => '30',
            'cvv' => '123',
            'card_holder' => 'Admin Prueba',
            'alias' => 'prueba-admin',
            'amount' => 3.01,
            'confirm_real_operation' => '1',
        ])
        ->assertRedirect(route('admin.payment-gateways.test'))
        ->assertSessionHasErrors('amount');

    $this->actingAs($admin)
        ->from(route('admin.payment-gateways.test'))
        ->post(route('admin.payment-gateways.test.charge'), [
            'customer_id' => $admin->customer->id,
            'token_id' => $token->id,
            'amount' => 10,
            'confirm_real_charge' => '1',
        ])
        ->assertRedirect(route('admin.payment-gateways.test'))
        ->assertSessionHasErrors('amount');

    expect(EfevooToken::query()->where('alias', 'prueba-admin')->exists())->toBeFalse()
        ->and(EfevooTransaction::query()->where('efevoo_token_id', $token->id)->exists())->toBeFalse();
});

it('blocks customer search and only exposes the logged-in admin tokens', function () {
    $admin = efevooTestAdmin();
    $other = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ])->fresh('customer');

    $ownToken = EfevooToken::query()->create([
        'customer_id' => $admin->customer->id,
        'card_token' => 'live_tok_own',
        'client_token' => 'live_clt_own',
        'card_last_four' => '1111',
        'card_expiration' => '1230',
        'card_holder' => 'Admin Propio',
        'alias' => 'propia',
        'environment' => 'production',
        'is_active' => true,
    ]);

    $foreignToken = EfevooToken::query()->create([
        'customer_id' => $other->customer->id,
        'card_token' => 'live_tok_foreign',
        'client_token' => 'live_clt_foreign',
        'card_last_four' => '4242',
        'card_expiration' => '1230',
        'card_holder' => 'Otro Cliente',
        'alias' => 'ajena',
        'environment' => 'production',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->getJson(route('admin.payment-gateways.test.customers', ['q' => $other->email]))
        ->assertForbidden();

    $this->actingAs($admin)
        ->get(route('admin.payment-gateways.test', ['customer_id' => $other->customer->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/PaymentGateways/Test')
            ->where('customer.id', $admin->customer->id)
            ->has('tokens', 1)
            ->where('tokens.0.id', $ownToken->id)
        );

    expect($foreignToken->customer_id)->toBe($other->customer->id);
});

it('rejects tokenizing or charging cards that belong to another customer', function () {
    bindFakeAdminEfevooGateway();
    $admin = efevooTestAdmin();
    $other = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ])->fresh('customer');

    $foreignToken = EfevooToken::query()->create([
        'customer_id' => $other->customer->id,
        'card_token' => 'live_tok_other',
        'client_token' => 'live_clt_other',
        'card_last_four' => '4242',
        'card_expiration' => '1230',
        'card_holder' => 'Otro Cliente',
        'alias' => 'ajena',
        'environment' => 'production',
        'is_active' => true,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.payment-gateways.test.tokenize'), [
            'customer_id' => $other->customer->id,
            'card_number' => '4111111111111111',
            'exp_month' => '12',
            'exp_year' => '30',
            'cvv' => '123',
            'card_holder' => 'Admin Prueba',
            'alias' => 'intento-ajeno',
            'amount' => 1.50,
            'confirm_real_operation' => '1',
        ])
        ->assertForbidden();

    $this->actingAs($admin)
        ->from(route('admin.payment-gateways.test'))
        ->post(route('admin.payment-gateways.test.charge'), [
            'token_id' => $foreignToken->id,
            'amount' => 1.50,
            'confirm_real_charge' => '1',
        ])
        ->assertRedirect(route('admin.payment-gateways.test'))
        ->assertSessionHasErrors('token_id');

    expect(EfevooToken::query()->where('alias', 'intento-ajeno')->exists())->toBeFalse()
        ->and(EfevooTransaction::query()->where('efevoo_token_id', $foreignToken->id)->exists())->toBeFalse();
});

it('rejects refunds and 3ds sessions that belong to another customer', function () {
    bindFakeAdminEfevooGateway();
    $admin = efevooTestAdmin();
    $other = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ])->fresh('customer');

    $foreignToken = EfevooToken::query()->create([
        'customer_id' => $other->customer->id,
        'card_token' => 'live_tok_refund',
        'client_token' => 'live_clt_refund',
        'card_last_four' => '4242',
        'card_expiration' => '1230',
        'card_holder' => 'Otro Cliente',
        'alias' => 'ajena-refund',
        'environment' => 'production',
        'is_active' => true,
    ]);

    $foreignTransaction = EfevooTransaction::query()->create([
        'efevoo_token_id' => $foreignToken->id,
        'transaction_id' => '908877',
        'reference' => 'ADM-TEST-FOREIGN',
        'amount' => 1.50,
        'currency' => 'MXN',
        'status' => EfevooTransaction::STATUS_APPROVED,
        'response_code' => '00',
        'response_message' => 'Aprobado',
        'transaction_type' => EfevooTransaction::TYPE_PAYMENT,
        'metadata' => [
            'admin_test' => true,
            'customer_id' => $other->customer->id,
        ],
        'processed_at' => now(),
    ]);

    $foreignSession = Efevoo3dsSession::query()->create([
        'customer_id' => $other->customer->id,
        'card_last_four' => '4242',
        'amount' => 1.50,
        'status' => 'redirect_required',
        'order_id' => 'ADM-3DS-FOREIGN',
        'url_3dsecure' => 'https://example.test/3ds',
        'token_3dsecure' => 'challenge-token',
    ]);

    $this->actingAs($admin)
        ->post(route('admin.payment-gateways.test.refund', ['transaction' => $foreignTransaction->id]))
        ->assertForbidden();

    $this->actingAs($admin)
        ->withSession([
            'admin_efevoo_test_3ds_customer_'.$foreignSession->id => $other->customer->id,
        ])
        ->get(route('admin.payment-gateways.test.3ds', ['session' => $foreignSession->id]))
        ->assertNotFound();

    expect($foreignTransaction->fresh()->status)->toBe(EfevooTransaction::STATUS_APPROVED);
});

it('keeps customer card registration blocked while admin tests bypass maintenance', function () {
    disableEfevooForAdminTests();

    $customer = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ])->fresh('customer');

    $this->actingAs($customer)
        ->get(route('payment-methods.create'))
        ->assertRedirect(route('payment-methods.index'));
});
