<?php

use App\Jobs\SendMembershipActivatedToActiveCampaignJob;
use App\Models\ActiveCampaignActivityLog;
use App\Models\User;
use App\Services\ActiveCampaign\ActiveCampaignService;
use App\Services\ActiveCampaign\Monitor\ActiveCampaignActivityRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

afterEach(function () {
    app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class)->reset();
});

beforeEach(function () {
    app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class)->reset();
    config([
        'services.activecampaign.endpoint' => 'https://activecampaign.test',
        'services.activecampaign.token' => 'testing-token-not-used',
        'services.activecampaign.enabled' => true,
        'activecampaign_monitor.enabled' => true,
        'services.activecampaign.list_new_users' => 1,
    ]);
});

it('records a successful contact sync without storing credentials', function () {
    Http::fake([
        'https://activecampaign.test/api/3/contact/sync' => Http::response([
            'contact' => ['id' => 55, 'email' => 'paciente@example.com'],
        ], 200),
    ]);

    $contactId = app(ActiveCampaignService::class)->syncContact([
        'email' => 'paciente@example.com',
        'first_name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Ruiz',
        'phone' => '5512345678',
        'gender' => 'Femenino',
        'birth_date' => '1990-01-01',
        'phone_country' => 'MX',
        'state' => 'CDMX',
    ]);

    expect($contactId)->toBe(55);

    $log = ActiveCampaignActivityLog::query()->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->status)->toBe('successful')
        ->and($log->http_status)->toBe(200)
        ->and($log->result_classification)->toBe('contact_update_confirmed')
        ->and(json_encode($log->request_payload))->not->toContain('testing-token-not-used')
        ->and(json_encode($log->request_payload))->not->toContain('1990-01-01')
        ->and($log->correlation_id)->not->toBeEmpty();
});

it('records http errors without changing the service null return', function () {
    Http::fake([
        'https://activecampaign.test/api/3/contact/sync' => Http::response(['message' => 'invalid'], 422),
    ]);

    $contactId = app(ActiveCampaignService::class)->syncContact([
        'email' => 'paciente@example.com',
        'first_name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Ruiz',
        'phone' => '5512345678',
        'gender' => 'Femenino',
        'birth_date' => '1990-01-01',
        'phone_country' => 'MX',
        'state' => 'CDMX',
    ]);

    expect($contactId)->toBeNull();

    $log = ActiveCampaignActivityLog::query()->latest('id')->first();
    expect($log->status)->toBe('failed')
        ->and($log->http_status)->toBe(422)
        ->and($log->error_category)->toBe('http_4xx');
});

it('treats http 200 with business errors as failed', function () {
    Http::fake([
        'https://activecampaign.test/api/3/contact/sync' => Http::response([
            'errors' => [['title' => 'invalid']],
        ], 200),
    ]);

    app(ActiveCampaignService::class)->syncContact([
        'email' => 'paciente@example.com',
        'first_name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Ruiz',
        'phone' => '5512345678',
        'gender' => 'Femenino',
        'birth_date' => '1990-01-01',
        'phone_country' => 'MX',
        'state' => 'CDMX',
    ]);

    $log = ActiveCampaignActivityLog::query()->latest('id')->first();
    expect($log->result_classification)->toBe('business_error')
        ->and($log->status)->toBe('failed');
});

it('records timeouts as uncertain and rethrows the original exception', function () {
    Http::fake(function () {
        throw new ConnectionException('Connection timed out');
    });

    $client = new \App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitoredHttpClient(
        'https://activecampaign.test',
        'testing-token-not-used',
        app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignActivityRecorder::class),
    );

    expect(fn () => $client->post('/contactTags', ['contactTag' => ['contact' => 10, 'tag' => 20]]))
        ->toThrow(ConnectionException::class);

    $log = ActiveCampaignActivityLog::query()->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->status)->toBe('uncertain');
});

it('records skipped operations when a rule disables the send', function () {
    config(['services.activecampaign.tag_abandoned_carts_enabled' => false]);

    $job = new \App\Jobs\SendCartAbandonedToActiveCampaignJob('paciente@example.com');
    $job->handle(app(ActiveCampaignService::class));

    $log = ActiveCampaignActivityLog::query()->where('record_kind', 'skipped')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->skip_reason)->toBe('tag_abandoned_carts_disabled')
        ->and($log->status)->toBe('skipped');
});

it('does not break the original service when the monitor table is missing', function () {
    Schema::drop('active_campaign_activity_logs');

    Http::fake([
        'https://activecampaign.test/api/3/contact/sync' => Http::response([
            'contact' => ['id' => 77],
        ], 200),
    ]);

    $contactId = app(ActiveCampaignService::class)->syncContact([
        'email' => 'paciente@example.com',
        'first_name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Ruiz',
        'phone' => '5512345678',
        'gender' => 'Femenino',
        'birth_date' => '1990-01-01',
        'phone_country' => 'MX',
        'state' => 'CDMX',
    ]);

    expect($contactId)->toBe(77);

    $this->artisan('migrate', ['--force' => true]);
});

it('records one business event with multiple http requests under the same correlation id', function () {
    Http::fake([
        'https://activecampaign.test/api/3/contact/sync' => Http::response(['contact' => ['id' => 9]], 200),
        'https://activecampaign.test/api/3/contactLists' => Http::response(['contactList' => ['id' => 1]], 200),
        'https://activecampaign.test/api/3/contactTags' => Http::response(['contactTag' => ['id' => 1]], 200),
    ]);

    app(ActiveCampaignService::class)->newRegistration([
        'email' => 'nuevo@example.com',
        'first_name' => 'Luis',
        'paternal_lastname' => 'Perez',
        'maternal_lastname' => 'Diaz',
        'phone' => '5511111111',
        'gender' => 'Masculino',
        'birth_date' => '1991-02-02',
        'phone_country' => 'MX',
        'state' => 'JAL',
    ]);

    $logs = ActiveCampaignActivityLog::query()->where('business_event', 'user_registered')->get();
    expect($logs)->toHaveCount(3)
        ->and($logs->pluck('correlation_id')->unique())->toHaveCount(1);
});

it('does not persist monitor rows when monitoring is disabled', function () {
    config(['activecampaign_monitor.enabled' => false]);

    Http::fake([
        'https://activecampaign.test/api/3/contact/sync' => Http::response(['contact' => ['id' => 3]], 200),
    ]);

    app(ActiveCampaignService::class)->syncContact([
        'email' => 'paciente@example.com',
        'first_name' => 'Ana',
        'paternal_lastname' => 'Lopez',
        'maternal_lastname' => 'Ruiz',
        'phone' => '5512345678',
        'gender' => 'Femenino',
        'birth_date' => '1990-01-01',
        'phone_country' => 'MX',
        'state' => 'CDMX',
    ]);

    expect(ActiveCampaignActivityLog::query()->count())->toBe(0);
});

it('captures user and customer from registration context', function () {
    $user = User::factory()->withRegularCustomer()->create([
        'email' => 'registro.monitor@example.com',
        'name' => 'Registro',
        'paternal_lastname' => 'Monitor',
    ]);

    Http::fake([
        'https://activecampaign.test/api/3/contact/sync' => Http::response(['contact' => ['id' => 88, 'email' => $user->email]], 200),
        'https://activecampaign.test/api/3/contactLists' => Http::response(['contactList' => ['id' => 1]], 200),
        'https://activecampaign.test/api/3/contactTags' => Http::response(['contactTag' => ['id' => 1, 'contact' => 88]], 200),
    ]);

    app(ActiveCampaignService::class)->newRegistration([
        'email' => $user->email,
        'first_name' => $user->name,
        'paternal_lastname' => $user->paternal_lastname,
        'maternal_lastname' => $user->maternal_lastname,
        'phone' => '5512345678',
        'gender' => 'Masculino',
        'birth_date' => '1991-02-02',
        'phone_country' => 'MX',
        'state' => 'JAL',
        'user_id' => $user->id,
        'customer_id' => $user->customer->id,
    ]);

    $logs = ActiveCampaignActivityLog::query()->where('business_event', 'user_registered')->get();
    expect($logs)->not->toBeEmpty()
        ->and($logs->pluck('customer_id')->unique()->all())->toBe([$user->customer->id])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$user->id])
        ->and($logs->pluck('ac_contact_id')->filter()->unique()->all())->toBe(['88'])
        ->and($logs->pluck('correlation_id')->unique())->toHaveCount(1);
});

it('resolves cart, customer and unique monitoring cart from a laboratory cart item', function () {
    $user = User::factory()->withRegularCustomer()->create(['email' => 'carrito.monitor@example.com']);
    $cart = \App\Models\Cart::query()->create([
        'user_id' => $user->id,
        'type' => \App\Enums\MonitoringCartType::Lab->value,
        'status' => \App\Enums\MonitoringCartStatus::Active->value,
        'total' => 100,
    ]);
    $item = \App\Models\LaboratoryCartItem::factory()->create([
        'customer_id' => $user->customer->id,
    ]);

    $resolved = app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContextResolver::class)
        ->fromCommand((object) ['item' => $item->fresh(['customer.user'])]);

    expect($resolved['customer_id'])->toBe($user->customer->id)
        ->and($resolved['user_id'])->toBe($user->id)
        ->and($resolved['entity_type'])->toBe('laboratory_cart_item')
        ->and($resolved['entity_id'])->toBe($item->id)
        ->and($resolved['cart_id'])->toBe($cart->id);
});

it('resolves a laboratory purchase onto monitor context', function () {
    $user = User::factory()->withRegularCustomer()->create(['email' => 'compra.monitor@example.com']);
    $purchase = \App\Models\LaboratoryPurchase::query()->create([
        'brand' => \App\Enums\LaboratoryBrand::OLAB->value,
        'gda_order_id' => 'GDA-MON-'.uniqid(),
        'name' => 'Paciente',
        'paternal_lastname' => 'Compra',
        'maternal_lastname' => 'Monitor',
        'phone' => '8111111111',
        'phone_country' => 'MX',
        'birth_date' => '1990-01-01',
        'street' => 'Calle',
        'number' => '1',
        'neighborhood' => 'Centro',
        'state' => 'Nuevo Leon',
        'city' => 'Monterrey',
        'zipcode' => '64000',
        'total_cents' => 10000,
        'gender' => \App\Enums\Gender::MALE->value,
        'customer_id' => $user->customer->id,
    ]);

    $resolved = app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContextResolver::class)
        ->fromCommand((object) ['purchase' => $purchase->fresh(['customer.user'])]);

    expect($resolved['purchase_id'])->toBe($purchase->id)
        ->and($resolved['customer_id'])->toBe($user->customer->id)
        ->and($resolved['entity_type'])->toBe('laboratory_purchase');
});

it('propagates customer context on a queued job without an authenticated session', function () {
    $user = User::factory()->withRegularCustomer()->create([
        'email' => 'membresia.monitor@example.com',
        'name' => 'Marta',
        'paternal_lastname' => 'Membresia',
    ]);
    $subscription = \App\Models\MedicalAttentionSubscription::query()->create([
        'customer_id' => $user->customer->id,
        'start_date' => now()->subDay(),
        'end_date' => now()->addYear(),
        'price_cents' => 30000,
        'type' => \App\Enums\MedicalSubscriptionType::REGULAR,
    ]);

    Http::fake([
        'https://activecampaign.test/api/3/contacts*' => Http::response([
            'contacts' => [['id' => 42, 'email' => $user->email]],
        ], 200),
        'https://activecampaign.test/api/3/contactTags' => Http::response([
            'contactTag' => ['id' => 9, 'contact' => 42, 'tag' => 21],
        ], 201),
    ]);

    \Illuminate\Support\Facades\Auth::logout();

    $subscription = $subscription->fresh(['customer.user']);
    $resolved = app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContextResolver::class)
        ->fromCommand((object) ['subscription' => $subscription]);

    app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class)->run(array_merge($resolved, [
        'business_event' => 'membership_activated',
        'origin' => 'queue_job',
        'job_class' => SendMembershipActivatedToActiveCampaignJob::class,
    ]), function () use ($subscription) {
        (new SendMembershipActivatedToActiveCampaignJob($subscription))
            ->handle(app(ActiveCampaignService::class));
    });

    $logs = ActiveCampaignActivityLog::query()->where('business_event', 'membership_activated')->orderBy('id')->get();
    $lookup = $logs->first(fn ($log) => $log->operation_type === 'contact_lookup' && $log->status === 'successful');
    $tag = $logs->firstWhere('operation_type', 'tag_add');

    expect($lookup)->not->toBeNull()
        ->and($tag)->not->toBeNull()
        ->and($lookup->correlation_id)->toBe($tag->correlation_id)
        ->and($lookup->customer_id)->toBe($user->customer->id)
        ->and($tag->customer_id)->toBe($user->customer->id)
        ->and($lookup->user_id)->toBe($user->id)
        ->and($lookup->ac_contact_id)->toBe('42')
        ->and($tag->ac_contact_id)->toBe('42');
});

it('captures an unambiguous contact id from lookup and reuses it on tag add', function () {
    $recorder = app(ActiveCampaignActivityRecorder::class);

    app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class)->run([
        'business_event' => 'membership_activated',
        'origin' => 'queue_job',
        'customer_id' => 4,
        'user_id' => 5,
    ], function () use ($recorder) {
        $recorder->recordHttp('GET', '/contacts', ['email' => 'unambiguous@example.com'], 200, [
            'contacts' => [['id' => 42, 'email' => 'unambiguous@example.com']],
        ], 15);
        $recorder->recordHttp('POST', '/contactTags', ['contactTag' => ['contact' => 42, 'tag' => 21]], 201, [
            'contactTag' => ['id' => 9, 'contact' => 42, 'tag' => 21],
        ], 18);
    });

    $lookup = ActiveCampaignActivityLog::query()->where('operation_type', 'contact_lookup')->latest('id')->first();
    $tag = ActiveCampaignActivityLog::query()->where('operation_type', 'tag_add')->latest('id')->first();

    expect($lookup?->ac_contact_id)->toBe('42')
        ->and($tag?->ac_contact_id)->toBe('42')
        ->and($lookup?->correlation_id)->toBe($tag?->correlation_id)
        ->and($lookup?->customer_id)->toBe(4);
});

it('does not assign a contact id when lookup returns multiple contacts', function () {
    Http::fake([
        'https://activecampaign.test/api/3/contacts*' => Http::response([
            'contacts' => [
                ['id' => 11, 'email' => 'dup@example.com'],
                ['id' => 12, 'email' => 'dup@example.com'],
            ],
        ], 200),
        'https://activecampaign.test/api/3/contactTags' => Http::response([
            'contactTag' => ['id' => 1, 'contact' => 11, 'tag' => 19],
        ], 201),
    ]);

    app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class)->run([
        'business_event' => 'cart_item_added',
        'origin' => 'queue_job',
    ], function () {
        app(ActiveCampaignService::class)->cartAdded('dup@example.com');
    });

    $lookup = ActiveCampaignActivityLog::query()->where('operation_type', 'contact_lookup')->latest('id')->first();
    expect($lookup?->ac_contact_id)->toBeNull();
});

it('keeps customer context across retry attempts', function () {
    $context = app(\App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext::class);
    $recorder = app(ActiveCampaignActivityRecorder::class);

    $context->run([
        'business_event' => 'cart_item_added',
        'origin' => 'queue_job',
        'customer_id' => 15,
        'user_id' => 16,
        'attempt' => 1,
    ], function () use ($context, $recorder) {
        $recorder->recordHttp('POST', '/contactTags', ['contactTag' => ['contact' => 1, 'tag' => 19]], 500, ['message' => 'fail'], 20, 'server');
        $context->merge(['attempt' => 2]);
        $recorder->recordHttp('POST', '/contactTags', ['contactTag' => ['contact' => 1, 'tag' => 19]], 200, ['contactTag' => ['id' => 2, 'contact' => 1]], 18);
    });

    $logs = ActiveCampaignActivityLog::query()->where('business_event', 'cart_item_added')->orderBy('id')->get();
    expect($logs)->toHaveCount(2)
        ->and($logs->pluck('customer_id')->unique()->all())->toBe([15])
        ->and($logs->pluck('correlation_id')->unique())->toHaveCount(1)
        ->and($logs->last()->ac_contact_id)->toBe('1');
});

it('records skipped cart operations with customer identifiers and without an auth session', function () {
    $user = User::factory()->withRegularCustomer()->create(['email' => 'omitido.monitor@example.com']);
    $item = \App\Models\LaboratoryCartItem::factory()->create([
        'customer_id' => $user->customer->id,
    ]);

    \Illuminate\Support\Facades\Auth::logout();
    (new \App\Jobs\SendCartAddedToActiveCampaignJob($item->fresh(['customer.user'])))
        ->handle(app(ActiveCampaignService::class));

    $log = ActiveCampaignActivityLog::query()->where('record_kind', 'skipped')->latest('id')->first();
    expect($log)->not->toBeNull()
        ->and($log->skip_reason)->toBe('non_production_environment')
        ->and($log->customer_id)->toBe($user->customer->id)
        ->and($log->user_id)->toBe($user->id)
        ->and($log->entity_type)->toBe('laboratory_cart_item');
});

it('classifies technical reads without a customer', function () {
    $log = app(ActiveCampaignActivityRecorder::class)->recordHttp(
        'GET',
        '/tags',
        [],
        200,
        ['tags' => []],
        12,
    );

    expect($log)->not->toBeNull()
        ->and($log->customer_id)->toBeNull()
        ->and($log->origin)->toBe('http_client');
});
