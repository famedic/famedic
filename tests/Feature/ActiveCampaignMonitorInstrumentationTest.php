<?php

use App\Models\ActiveCampaignActivityLog;
use App\Services\ActiveCampaign\ActiveCampaignService;
use App\Services\ActiveCampaign\Monitor\ActiveCampaignActivityRecorder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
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
