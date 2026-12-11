<?php

use App\Models\LaboratoryAppointment;
use App\Models\User;
use App\Services\Api\V1\Audit\AppointmentConciergeAuditRecorder;
use App\Services\Api\V1\Audit\AuditActorResolver;
use App\Services\Api\V1\Audit\AuditEventDefinitions;
use App\Services\Api\V1\Audit\AuditEventWriter;
use App\Services\Api\V1\Audit\AuditMetadataNormalizer;
use App\Support\Api\V1\LaboratoryAppointmentSupport;

beforeEach(function () {
    config()->set('api_v1.audit.enabled', true);
    app()->forgetInstance(AuditMetadataNormalizer::class);
    app()->forgetInstance(AuditEventWriter::class);
    app()->forgetInstance(AppointmentConciergeAuditRecorder::class);
    app()->forgetInstance(AuditActorResolver::class);
});

afterEach(function () {
    config()->set('api_v1.audit.enabled', false);
});

test('titular puede cancelar su cita confirmada con soft delete y auditoría', function () {
    $user = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ]);
    $appointment = LaboratoryAppointment::factory()->create([
        'customer_id' => $user->customer->id,
        'confirmed_at' => now(),
    ]);

    $this->actingAs($user)
        ->delete(route('laboratory-appointments.destroy', $appointment))
        ->assertRedirect(route('home'));

    expect(LaboratoryAppointment::withTrashed()->find($appointment->id)->deleted_at)->not->toBeNull();

    $event = DB::table('api_v1_audit_events')
        ->where('event_name', AuditEventDefinitions::EVENT_APPOINTMENTS_CANCELLED)
        ->where('resource_key', (string) $appointment->id)
        ->latest('id')
        ->first();

    expect($event)->not->toBeNull()
        ->and($event->user_id)->toBe($user->id)
        ->and(json_decode($event->metadata, true)['request_channel'] ?? null)
        ->toBe('first_party_web')
        ->and(app(LaboratoryAppointmentSupport::class)->resolveAppointment(
            $user->customer,
            $appointment->brand,
        ))->toBeNull();

    $this->actingAs($user)
        ->delete(route('laboratory-appointments.destroy', $appointment))
        ->assertNotFound();

    expect(DB::table('api_v1_audit_events')
        ->where('event_name', AuditEventDefinitions::EVENT_APPOINTMENTS_CANCELLED)
        ->where('resource_key', (string) $appointment->id)
        ->count())->toBe(1);
});

test('titular no puede cancelar una cita ajena', function () {
    $owner = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ]);
    $other = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ]);
    $appointment = LaboratoryAppointment::factory()->create([
        'customer_id' => $owner->customer->id,
    ]);

    $this->actingAs($other)
        ->delete(route('laboratory-appointments.destroy', $appointment))
        ->assertNotFound();

    expect(LaboratoryAppointment::find($appointment->id))->not->toBeNull();
});

test('requiere autenticación y no cancela una cita con compra pagada', function () {
    $user = User::factory()->withCompleteProfile()->withRegularCustomer()->create([
        'documentation_accepted_at' => now(),
    ]);
    $appointment = LaboratoryAppointment::factory()->create([
        'customer_id' => $user->customer->id,
        'laboratory_purchase_id' => \App\Models\LaboratoryPurchase::factory()->create([
            'brand' => \App\Enums\LaboratoryBrand::OLAB->value,
            'gda_order_id' => 'GDA-R05-CANCEL-TEST',
            'name' => 'R05',
            'paternal_lastname' => 'CANCEL',
            'maternal_lastname' => 'TEST',
            'phone' => '5512345678',
            'phone_country' => 'MX',
            'birth_date' => '1990-01-01',
            'gender' => \App\Enums\Gender::MALE->value,
            'street' => 'QA',
            'number' => '1',
            'neighborhood' => 'QA',
            'state' => 'Ciudad de México',
            'city' => 'Ciudad de México',
            'zipcode' => '01000',
            'total_cents' => 100,
            'customer_id' => $user->customer->id,
        ])->id,
    ]);

    $this->delete(route('laboratory-appointments.destroy', $appointment))
        ->assertRedirect(route('login'));

    $this->actingAs($user)
        ->delete(route('laboratory-appointments.destroy', $appointment))
        ->assertStatus(409);

    expect(LaboratoryAppointment::find($appointment->id))->not->toBeNull();
});
