<?php

use App\Models\EfevooGatewayAuditLog;
use App\Services\EfevooPay\EfevooGatewayAuditLogger;
use App\Services\EfevooPay\MockEfevooPayGateway;

test('el logger registra el intento antes de completar la operación', function () {
    $logger = app(EfevooGatewayAuditLogger::class);

    $log = $logger->begin([
        'operation' => EfevooGatewayAuditLog::OPERATION_TOKENIZE,
        'purpose' => 'card_enrollment',
        'amount' => 1.50,
        'card_number' => '4111111111113151',
        'customer_id' => null,
    ]);

    expect($log)->not->toBeNull();
    expect($log->status)->toBe(EfevooGatewayAuditLog::STATUS_INITIATED);
    expect($log->sent_to_processor)->toBeFalse();
    expect($log->amount_cents)->toBe(150);
    expect($log->card_last_four)->toBe('3151');
    expect($log->initiated_at)->not->toBeNull();
    expect(json_encode($log->context))->not->toContain('4111111111113151');

    $logger->markSent($log);
    $logger->complete($log->fresh(), [
        'success' => true,
        'data' => [
            'codigo' => '00',
            'token_usuario' => 'secret-token-value',
            'descripcion' => 'Aprobado',
        ],
    ]);

    $log->refresh();

    expect($log->status)->toBe(EfevooGatewayAuditLog::STATUS_APPROVED);
    expect($log->sent_to_processor)->toBeTrue();
    expect(json_encode($log->processor_response))->not->toContain('secret-token-value');
});

test('marca como anómalo un alta de tarjeta con monto distinto a 1.50', function () {
    $log = app(EfevooGatewayAuditLogger::class)->begin([
        'operation' => EfevooGatewayAuditLog::OPERATION_3DS_INIT,
        'purpose' => 'card_enrollment',
        'amount' => 5.00,
        'card_number' => '4111111111111111',
    ]);

    expect($log->amount_anomaly)->toBeTrue();
    expect($log->anomaly_flags)->toContain('enrollment_amount_differs_from_expected');
    expect($log->anomaly_flags)->toContain('enrollment_amount_exceeds_max');
});

test('el admin puede ver el listado de auditoría de cobros', function () {
    \Spatie\Permission\Models\Permission::findOrCreate('efevoo-audit.manage', 'web');

    $admin = \App\Models\User::factory()->withAdministrator()->create();
    $admin->administrator->givePermissionTo('efevoo-audit.manage');

    app(EfevooGatewayAuditLogger::class)->begin([
        'operation' => EfevooGatewayAuditLog::OPERATION_CHARGE,
        'purpose' => 'checkout',
        'amount' => 41.00,
        'card_last_four' => '3151',
        'reference' => 'LAB-AUDIT-1',
    ]);

    $this->actingAs($admin)
        ->get(route('admin.efevoo-audit.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/EfevooGatewayAuditLogs')
            ->has('logs.data', 1)
            ->where('logs.data.0.card_last_four', '3151')
        );

    $logId = EfevooGatewayAuditLog::query()->value('id');

    $this->actingAs($admin)
        ->get(route('admin.efevoo-audit.show', $logId))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/EfevooGatewayAuditLog')
            ->where('log.card_last_four', '3151')
        );
});

test('el mock de tokenización deja rastro de auditoría', function () {
    $user = \App\Models\User::factory()->withRegularCustomer()->create();
    $customer = $user->customer;

    app(MockEfevooPayGateway::class)->tokenizeCard([
        'card_number' => '4111111111111111',
        'expiration' => '1230',
        'cvv' => '123',
        'card_holder' => 'TEST USER',
        'alias' => 'Visa audit',
        'amount' => 1.50,
    ], $customer->id);

    $log = EfevooGatewayAuditLog::query()->latest('id')->first();

    expect($log)->not->toBeNull();
    expect($log->operation)->toBe(EfevooGatewayAuditLog::OPERATION_TOKENIZE);
    expect($log->amount_cents)->toBe(150);
    expect($log->is_mock)->toBeTrue();
    expect($log->card_last_four)->toBe('1111');
});
