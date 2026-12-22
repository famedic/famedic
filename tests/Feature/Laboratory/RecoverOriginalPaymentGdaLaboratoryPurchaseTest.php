<?php

use App\Actions\Laboratories\CreateGDAQuotationAction;
use App\Actions\Laboratories\RecoverUncertainGdaLaboratoryPurchaseAction;
use App\Actions\Transactions\RefundTransactionAction;
use App\Enums\CouponPurchaseType;
use App\Enums\GdaOrderStatus;
use App\Enums\Gender;
use App\Enums\LaboratoryBrand;
use App\Enums\OriginalPaymentFinancialStatus;
use App\Enums\OriginalPaymentRecoveryStatus;
use App\Exceptions\GdaOrderDefinitiveException;
use App\Exceptions\GdaOrderResultUncertainException;
use App\Models\Administrator;
use App\Models\Coupon;
use App\Models\CouponTransaction;
use App\Models\CouponUser;
use App\Models\LaboratoryAppointment;
use App\Models\LaboratoryOriginalPaymentRecovery;
use App\Models\LaboratoryPurchase;
use App\Models\LaboratoryPurchaseItem;
use App\Models\LaboratoryStore;
use App\Models\LaboratoryTest;
use App\Models\Permission;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    config(['services.gda.force_real_api' => true]);
    Notification::fake();
});

function originalPaymentCustomer(): \App\Models\Customer
{
    return User::factory()
        ->withCompleteProfile()
        ->withRegularCustomer()
        ->create(['documentation_accepted_at' => now()])
        ->fresh(['customer'])
        ->customer;
}

function originalPaymentAdmin(): User
{
    Permission::firstOrCreate([
        'name' => 'laboratory-purchases.manage.recover-gda-original-payment',
        'guard_name' => 'web',
    ]);
    Permission::firstOrCreate([
        'name' => 'laboratory-purchases.manage',
        'guard_name' => 'web',
    ]);
    Permission::firstOrCreate([
        'name' => 'laboratory-purchases.manage.recover-gda',
        'guard_name' => 'web',
    ]);

    $user = User::factory()->create();
    $administrator = Administrator::factory()->create(['user_id' => $user->id]);
    $role = Role::firstOrCreate(['name' => 'Administrador', 'guard_name' => 'web']);
    $administrator->assignRole($role);
    $administrator->givePermissionTo('laboratory-purchases.manage.recover-gda-original-payment');
    $administrator->givePermissionTo('laboratory-purchases.manage');
    $administrator->givePermissionTo('laboratory-purchases.manage.recover-gda');

    return $user;
}

function originalPaymentFailedPurchase(
    \App\Models\Customer $customer,
    LaboratoryTest $test,
    array $transactionAttributes = [],
    int $totalCents = 39900,
    bool $withAppointment = false,
): LaboratoryPurchase {
    $purchase = LaboratoryPurchase::create([
        'customer_id' => $customer->id,
        'gda_order_id' => '0',
        'gda_status' => GdaOrderStatus::Failed,
        'brand' => $test->brand,
        'name' => 'Paciente',
        'paternal_lastname' => 'Prueba',
        'maternal_lastname' => 'Original',
        'phone' => '8180000000',
        'phone_country' => 'MX',
        'birth_date' => '1990-01-01',
        'gender' => Gender::MALE,
        'street' => 'Calle',
        'number' => '1',
        'neighborhood' => 'Centro',
        'state' => 'Nuevo León',
        'city' => 'Monterrey',
        'zipcode' => '64000',
        'total_cents' => $totalCents,
    ]);

    LaboratoryPurchaseItem::create([
        'laboratory_purchase_id' => $purchase->id,
        'name' => $test->name,
        'description' => $test->description,
        'gda_id' => $test->gda_id,
        'price_cents' => $totalCents,
    ]);

    $transaction = Transaction::factory()->create(array_merge([
        'transaction_amount_cents' => $totalCents,
        'payment_method' => 'efevoopay',
        'gateway' => 'efevoopay',
        'payment_status' => null,
        'gateway_status' => 'completed',
        'gateway_transaction_id' => '652041',
        'reference_id' => 'LAB-TEST-ORIGINAL',
    ], $transactionAttributes));

    $purchase->transactions()->attach($transaction);

    if ($withAppointment) {
        $store = LaboratoryStore::factory()->create([
            'brand' => $test->brand,
            'name' => 'Sucursal QA',
            'state' => 'Nuevo León',
            'address' => 'Calle QA 1',
            'weekly_hours' => '07:00-17:00',
            'saturday_hours' => '07:00-12:00',
            'sunday_hours' => 'Cerrado',
            'google_maps_url' => 'https://example.test/map',
        ]);
        LaboratoryAppointment::query()->create([
            'customer_id' => $customer->id,
            'laboratory_purchase_id' => $purchase->id,
            'laboratory_store_id' => $store->id,
            'brand' => $test->brand,
            'patient_name' => 'Paciente',
            'patient_paternal_lastname' => 'Prueba',
            'patient_maternal_lastname' => 'Original',
            'patient_birth_date' => '1990-01-01',
            'patient_gender' => Gender::MALE,
            'patient_phone' => '8180000000',
            'patient_phone_country' => 'MX',
            'appointment_date' => now()->addDay(),
            'confirmed_at' => now(),
        ]);
    }

    return $purchase->fresh(['customer.user', 'laboratoryPurchaseItems', 'transactions', 'laboratoryAppointment']);
}

function originalPaymentReconcileAndCorrect(LaboratoryPurchase $purchase, User $admin, string $status = 'confirmed_applied'): void
{
    test()->actingAs($admin)->post(route('admin.laboratory-purchases.original-payment-reconciliation', $purchase), [
        'financial_status' => $status,
        'provider_verification_reference' => 'PROV-REF-1',
        'reason' => 'Verificación manual con el proveedor de pagos.',
        'gda_absence_verified' => true,
        'gda_verification_reference' => 'GDA-REF-1',
        'gda_verification_reason' => 'GDA confirmó que no existe pedido para la requisición.',
    ])->assertRedirect();

    if ($status === OriginalPaymentFinancialStatus::ConfirmedApplied->value) {
        test()->actingAs($admin)->post(route('admin.laboratory-purchases.original-payment-correction', $purchase))
            ->assertRedirect();
    }
}

function originalPaymentMockGdaSuccess(): void
{
    test()->mock(CreateGDAQuotationAction::class, function ($mock) {
        $mock->shouldReceive('__invoke')
            ->once()
            ->andReturn([
                'id' => 'GZ0L009911',
                'infogda_consecutivo' => 25273911,
            ]);
    });
}

test('admin show exposes original payment recovery before reconciliation', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::JENNER->value,
        'famedic_price_cents' => 46000,
        'gda_id' => 'LAB-ORIG-SHOW',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test, totalCents: 46000);
    $admin = originalPaymentAdmin();

    $this->actingAs($admin)
        ->get(route('admin.laboratory-purchases.show', $purchase))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/LaboratoryPurchase')
            ->where('canRecoverGdaWithOriginalPayment', true)
            ->where('gdaOriginalPaymentRecoverPreview.eligible', false)
            ->has('gdaOriginalPaymentRecoverPreview.block_reasons'));
});

test('efevoopay original payment recovery succeeds after confirmed charge', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'requires_appointment' => false,
        'famedic_price_cents' => 99999,
        'gda_id' => 'LAB-ORIG-1',
        'name' => 'Estudio catalogo actual',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test, totalCents: 206429);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);
    originalPaymentMockGdaSuccess();

    $txCount = Transaction::withTrashed()->count();
    $couponCount = Coupon::count();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperar pedido cobrado sin folio GDA.',
    ])->assertRedirect(route('admin.laboratory-purchases.show', $purchase));

    $purchase->refresh();
    $item = $purchase->laboratoryPurchaseItems->first();

    expect($purchase->gda_status)->toBe(GdaOrderStatus::Confirmed)
        ->and($purchase->gda_order_id)->toBe('GZ0L009911')
        ->and((int) $purchase->gda_consecutivo)->toBe(25273911)
        ->and((int) $item->price_cents)->toBe(206429)
        ->and($item->name)->toBe($test->name)
        ->and(Transaction::withTrashed()->count())->toBe($txCount)
        ->and(Coupon::count())->toBe($couponCount)
        ->and(LaboratoryOriginalPaymentRecovery::query()->where('laboratory_purchase_id', $purchase->id)->where('status', OriginalPaymentRecoveryStatus::Confirmed)->exists())->toBeTrue();
});

test('odessa original payment recovery succeeds after confirmed charge', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::SWISSLAB->value,
        'requires_appointment' => false,
        'famedic_price_cents' => 57400,
        'gda_id' => 'LAB-ORIG-ODS',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test, [
        'payment_method' => 'odessa',
        'gateway' => 'odessa',
        'payment_status' => 'completed',
        'gateway_status' => 'completed',
        'gateway_transaction_id' => '1429857656',
        'reference_id' => '1429857656',
    ], 57400);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);
    originalPaymentMockGdaSuccess();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperar pedido Odessa cobrado sin folio.',
    ])->assertRedirect();

    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Confirmed);
});

test('recovery reactivates cancelled original payment after reconciliation', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::JENNER->value,
        'requires_appointment' => false,
        'famedic_price_cents' => 46000,
        'gda_id' => 'LAB-ORIG-REACT',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test, [
        'gateway_status' => 'refunded',
        'gateway_transaction_id' => '652053',
        'gateway_response' => [
            'success' => true,
            'status' => 200,
            'data' => ['error' => 'Error', 'mensaje' => 'No se puede cancelar la transaccion: Sin información'],
        ],
    ], 46000);

    $transaction = $purchase->transactions->first();
    $transaction->forceFill(['refunded_at' => now()])->save();
    $transaction->delete();

    $admin = originalPaymentAdmin();
    test()->actingAs($admin)->post(route('admin.laboratory-purchases.original-payment-reconciliation', $purchase), [
        'financial_status' => 'confirmed_applied',
        'provider_verification_reference' => 'PROV-REF-REACT',
        'reason' => 'Verificación manual con el proveedor de pagos.',
        'gda_absence_verified' => true,
        'gda_verification_reference' => 'GDA-REF-REACT',
        'gda_verification_reason' => 'GDA confirmó que no existe pedido para la requisición.',
    ])->assertRedirect();

    originalPaymentMockGdaSuccess();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperar y reactivar el pago original cancelado.',
    ])->assertRedirect();

    $restored = Transaction::withTrashed()->find($transaction->id);
    $reconciliation = \App\Models\LaboratoryOriginalPaymentReconciliation::query()
        ->where('laboratory_purchase_id', $purchase->id)
        ->latest('id')
        ->first();

    expect($purchase->fresh()->gda_order_id)->toBe('GZ0L009911')
        ->and($restored->trashed())->toBeFalse()
        ->and($restored->refunded_at)->toBeNull()
        ->and($restored->gateway_status)->toBe('completed')
        ->and($reconciliation?->correction_applied_at)->not->toBeNull()
        ->and($restored->gateway_response['data']['mensaje'] ?? null)->toContain('No se puede cancelar');
});

test('soft deleted reconciled transaction can be recovered', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::JENNER->value,
        'requires_appointment' => false,
        'famedic_price_cents' => 46000,
        'gda_id' => 'LAB-ORIG-DEL',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test, [
        'gateway_status' => 'refunded',
        'gateway_transaction_id' => '652053',
        'gateway_response' => [
            'success' => true,
            'status' => 200,
            'data' => ['error' => 'Error', 'mensaje' => 'No se puede cancelar la transaccion: Sin información'],
        ],
    ], 46000);

    $transaction = $purchase->transactions->first();
    $transaction->forceFill(['refunded_at' => now()])->save();
    $transaction->delete();

    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase->fresh(['transactions']), $admin);
    originalPaymentMockGdaSuccess();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperar compra con transacción conciliada.',
    ])->assertRedirect();

    $restored = Transaction::withTrashed()->find($transaction->id);
    expect($purchase->fresh()->gda_order_id)->toBe('GZ0L009911')
        ->and($restored->trashed())->toBeFalse()
        ->and($restored->refunded_at)->toBeNull()
        ->and($restored->gateway_response['data']['mensaje'] ?? null)->toContain('No se puede cancelar');
});

test('recovery is blocked when refund is confirmed', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-REF',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin, 'refund_confirmed');

    $this->mock(CreateGDAQuotationAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Intento con devolución confirmada.',
    ])->assertRedirect();

    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Failed);
});

test('recovery is blocked when refund is pending', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-PEND',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin, 'refund_pending');

    $this->mock(CreateGDAQuotationAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Intento con devolución pendiente.',
    ])->assertRedirect();

    expect($purchase->fresh()->gda_order_id)->toBe('0');
});

test('recovery is blocked when charge evidence is missing', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-NOEV',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test, [
        'gateway_transaction_id' => null,
        'reference_id' => 'pending',
    ]);
    $admin = originalPaymentAdmin();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.original-payment-reconciliation', $purchase), [
        'financial_status' => 'confirmed_applied',
        'provider_verification_reference' => 'PROV-REF-1',
        'reason' => 'Verificación manual con el proveedor de pagos.',
        'gda_absence_verified' => true,
        'gda_verification_reference' => 'GDA-REF-1',
        'gda_verification_reason' => 'GDA confirmó que no existe pedido para la requisición.',
    ]);
    $this->actingAs($admin)->post(route('admin.laboratory-purchases.original-payment-correction', $purchase));

    $this->mock(CreateGDAQuotationAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Intento sin evidencia de cargo.',
    ])->assertRedirect();

    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Failed);
});

test('recovery is blocked when gda order is already confirmed', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-CONF',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $purchase->update([
        'gda_status' => GdaOrderStatus::Confirmed,
        'gda_order_id' => 'GZ0L000111',
        'gda_consecutivo' => 11111111,
    ]);
    $admin = originalPaymentAdmin();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Intento sobre pedido ya confirmado.',
    ])->assertForbidden();
});

test('recovery is blocked when incompatible compensation exists', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-COMP',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $coupon = Coupon::factory()->create([
        'remaining_cents' => 0,
        'amount_cents' => 39900,
    ]);
    CouponTransaction::create([
        'coupon_id' => $coupon->id,
        'user_id' => $customer->user_id,
        'purchase_type' => CouponPurchaseType::Lab,
        'purchase_id' => $purchase->id,
        'amount_used_cents' => 39900,
    ]);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);

    $this->mock(CreateGDAQuotationAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Intento con compensación previa.',
    ])->assertRedirect();

    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Failed);
});

test('simultaneous recovery requests are blocked by lock', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-LOCK',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);

    $lock = Cache::lock('gda-recover-original:'.$purchase->id, 120);
    expect($lock->get())->toBeTrue();

    $this->mock(CreateGDAQuotationAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Segundo intento simultáneo de recuperación.',
    ])->assertRedirect();

    $lock->release();
    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Failed);
});

test('unauthorized users cannot recover with original payment', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-AUTH',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);

    $customerResponse = $this->actingAs($customer->user)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Intento de cliente no autorizado.',
    ]);
    expect($customerResponse->status())->toBeIn([403, 404]);

    $admin = User::factory()->create();
    Administrator::factory()->create(['user_id' => $admin->id]);

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Intento de admin sin permiso.',
    ])->assertForbidden();
});

test('gda failure before sending the order does not refund or charge', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-FAIL',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);

    $this->mock(CreateGDAQuotationAction::class, function ($mock) {
        $mock->shouldReceive('__invoke')->once()->andThrow(new GdaOrderDefinitiveException);
    });
    $this->mock(RefundTransactionAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());

    $txCount = Transaction::withTrashed()->count();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperación con fallo de preparación GDA.',
    ])->assertRedirect();

    $attempt = LaboratoryOriginalPaymentRecovery::query()->where('laboratory_purchase_id', $purchase->id)->latest('id')->first();
    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Failed)
        ->and(Transaction::withTrashed()->count())->toBe($txCount)
        ->and($attempt->status)->toBe(OriginalPaymentRecoveryStatus::FailedBeforeSend)
        ->and($attempt->failure_stage)->toBe('gda_preparation');
});

test('timeout after sending the order marks uncertain and blocks retry', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-TO',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);

    $this->mock(CreateGDAQuotationAction::class, function ($mock) {
        $mock->shouldReceive('__invoke')->once()->andThrow(new GdaOrderResultUncertainException('gda_connection_error'));
    });

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperación con timeout posterior al envío.',
    ])->assertRedirect();

    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Uncertain);

    $this->mock(CreateGDAQuotationAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());
    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Segundo intento después de incertidumbre.',
    ])->assertRedirect();
});

test('persistence failure after successful gda response blocks a second post', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-PERS',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);
    originalPaymentMockGdaSuccess();

    LaboratoryPurchase::updating(function (LaboratoryPurchase $model) use ($purchase) {
        if ((int) $model->id === (int) $purchase->id && $model->gda_status === GdaOrderStatus::Confirmed) {
            throw new RuntimeException('forced persistence failure');
        }
    });

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperación con fallo de persistencia local.',
    ])->assertRedirect();

    $fresh = $purchase->fresh();
    expect($fresh->gda_status)->toBe(GdaOrderStatus::Uncertain)
        ->and($fresh->gda_order_id)->toBe('GZ0L009911');

    $this->mock(CreateGDAQuotationAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());
    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Segundo intento tras fallo de persistencia.',
    ])->assertRedirect();
});

test('original appointment studies prices and folio are preserved', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'requires_appointment' => true,
        'famedic_price_cents' => 11111,
        'gda_id' => 'LAB-ORIG-APT',
        'name' => 'Nombre catalogo nuevo',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test, totalCents: 46000, withAppointment: true);
    $appointmentId = $purchase->laboratoryAppointment->id;
    $itemName = $purchase->laboratoryPurchaseItems->first()->name;
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);
    originalPaymentMockGdaSuccess();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperar conservando cita y precios originales.',
    ])->assertRedirect();

    $purchase->refresh()->load(['laboratoryAppointment', 'laboratoryPurchaseItems']);
    expect($purchase->laboratoryAppointment->id)->toBe($appointmentId)
        ->and($purchase->laboratoryPurchaseItems->first()->name)->toBe($itemName)
        ->and((int) $purchase->laboratoryPurchaseItems->first()->price_cents)->toBe(46000)
        ->and($purchase->gda_order_id)->toBe('GZ0L009911');
});

test('recovery does not create charges refunds coupons or extra transactions', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-SAFE',
    ]);
    $purchase = originalPaymentFailedPurchase($customer, $test);
    $admin = originalPaymentAdmin();
    originalPaymentReconcileAndCorrect($purchase, $admin);
    originalPaymentMockGdaSuccess();

    $this->mock(RefundTransactionAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());
    $this->mock(\App\Actions\EfevooPay\ChargeEfevooPaymentMethodAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());
    $this->mock(\App\Actions\Odessa\ChargeOdessaAction::class, fn ($mock) => $mock->shouldReceive('__invoke')->never());

    $txCount = Transaction::withTrashed()->count();
    $couponTx = CouponTransaction::count();

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda-original-payment', $purchase), [
        'reason' => 'Recuperación sin movimientos financieros nuevos.',
    ])->assertRedirect();

    $transaction = Transaction::withTrashed()->find($purchase->transactions->first()->id);
    expect(Transaction::withTrashed()->count())->toBe($txCount)
        ->and(CouponTransaction::count())->toBe($couponTx)
        ->and($transaction->gateway_response)->toBe($purchase->transactions->first()->gateway_response);
});

test('existing balance coupon recovery still works', function () {
    $customer = originalPaymentCustomer();
    $test = LaboratoryTest::factory()->create([
        'brand' => LaboratoryBrand::OLAB->value,
        'requires_appointment' => false,
        'famedic_price_cents' => 39900,
        'gda_id' => 'LAB-ORIG-BAL',
    ]);
    $purchase = LaboratoryPurchase::create([
        'customer_id' => $customer->id,
        'gda_order_id' => '0',
        'gda_status' => GdaOrderStatus::Uncertain,
        'brand' => $test->brand,
        'name' => 'Paciente',
        'paternal_lastname' => 'Prueba',
        'maternal_lastname' => 'Saldo',
        'phone' => '8180000000',
        'phone_country' => 'MX',
        'birth_date' => '1990-01-01',
        'gender' => Gender::MALE,
        'street' => 'Calle',
        'number' => '1',
        'neighborhood' => 'Centro',
        'state' => 'Nuevo León',
        'city' => 'Monterrey',
        'zipcode' => '64000',
        'total_cents' => 39900,
        'has_gda_warning' => true,
    ]);
    LaboratoryPurchaseItem::create([
        'laboratory_purchase_id' => $purchase->id,
        'name' => $test->name,
        'gda_id' => $test->gda_id,
        'price_cents' => 39900,
    ]);
    $transaction = Transaction::factory()->create([
        'transaction_amount_cents' => 39900,
        'payment_method' => 'efevoopay',
        'payment_status' => 'completed',
        'gateway_status' => 'completed',
    ]);
    $purchase->transactions()->attach($transaction);
    $coupon = Coupon::factory()->create([
        'remaining_cents' => 39900,
        'amount_cents' => 39900,
    ]);
    CouponUser::create([
        'coupon_id' => $coupon->id,
        'user_id' => $customer->user_id,
        'assigned_at' => now(),
    ]);
    $admin = originalPaymentAdmin();

    $this->mock(CreateGDAQuotationAction::class, function ($mock) {
        $mock->shouldReceive('__invoke')->once()->andReturn([
            'id' => 'GZ0L000999',
            'infogda_consecutivo' => 25273599,
        ]);
    });

    $this->actingAs($admin)->post(route('admin.laboratory-purchases.recover-gda', $purchase), [
        'coupon_id' => $coupon->id,
    ])->assertRedirect();

    expect($purchase->fresh()->gda_status)->toBe(GdaOrderStatus::Confirmed)
        ->and(app(RecoverUncertainGdaLaboratoryPurchaseAction::class)->canRecover($purchase->fresh()))->toBeFalse();
});
