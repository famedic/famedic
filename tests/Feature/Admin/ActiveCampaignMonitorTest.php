<?php

use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use App\Models\User;
use App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorBackfillService;
use Spatie\Permission\Models\Permission;

function acMonitorAdmin(bool $allowed = true): User
{
    Permission::findOrCreate('activecampaign.manage', 'web');
    $user = User::factory()->withAdministrator()->create();
    if ($allowed) {
        $user->administrator->givePermissionTo('activecampaign.manage');
    }

    return $user;
}

function acMonitorLog(array $overrides = []): ActiveCampaignActivityLog
{
    $event = ActiveCampaignActivityEvent::query()->create([
        'correlation_id' => $overrides['correlation_id'] ?? 'corr-'.uniqid(),
        'business_event' => $overrides['business_event'] ?? 'user_registered',
        'status' => $overrides['event_status'] ?? 'successful',
        'environment' => 'testing',
        'started_at' => now(),
        'attempts' => $overrides['attempt'] ?? 1,
        'customer_id' => $overrides['customer_id'] ?? null,
        'user_id' => $overrides['user_id'] ?? null,
        'entity_type' => $overrides['entity_type'] ?? null,
        'entity_id' => $overrides['entity_id'] ?? null,
        'cart_id' => $overrides['cart_id'] ?? null,
        'purchase_id' => $overrides['purchase_id'] ?? null,
        'origin' => $overrides['origin'] ?? 'queue_job',
    ]);

    return ActiveCampaignActivityLog::query()->create(array_merge([
        'correlation_id' => $event->correlation_id,
        'event_id' => $event->id,
        'record_kind' => 'http_request',
        'business_event' => $event->business_event,
        'operation_type' => 'contact_sync',
        'status' => 'successful',
        'http_status' => 200,
        'duration_ms' => 120,
        'attempt' => 1,
        'environment' => 'testing',
        'customer_id' => 15,
        'requested_at' => now(),
        'responded_at' => now(),
        'request_payload' => ['email' => 'p***@example.com'],
        'response_payload' => ['contact' => ['id' => 1]],
    ], $overrides, ['event_id' => $event->id, 'correlation_id' => $event->correlation_id]));
}

it('forbids administrators without activecampaign permission', function () {
    $this->actingAs(acMonitorAdmin(false))
        ->get(route('admin.active-campaign-monitor.index'))
        ->assertForbidden();
});

it('renders the monitor dashboard for authorized admins', function () {
    acMonitorLog();

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Admin/ActiveCampaignMonitor')
            ->where('tab', 'dashboard')
            ->has('dashboard.kpis')
            ->where('dashboard.kpis.http_requests', 1)
            ->where('dashboard.kpis.business_events', 1)
        );
});

it('does not count skipped operations as http requests', function () {
    acMonitorLog();
    acMonitorLog([
        'record_kind' => 'skipped',
        'status' => 'skipped',
        'http_status' => null,
        'operation_type' => 'skipped',
        'skip_reason' => 'non_production_environment',
        'correlation_id' => 'skip-'.uniqid(),
    ]);

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index', ['period' => 'today']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('dashboard.kpis.http_requests', 1)
            ->where('dashboard.kpis.skipped_operations', 1)
        );
});

it('counts retries without duplicating business events', function () {
    $log = acMonitorLog(['attempt' => 1]);
    ActiveCampaignActivityLog::query()->create([
        'correlation_id' => $log->correlation_id,
        'event_id' => $log->event_id,
        'record_kind' => 'http_request',
        'business_event' => $log->business_event,
        'operation_type' => 'contact_sync',
        'status' => 'successful',
        'http_status' => 200,
        'duration_ms' => 80,
        'attempt' => 2,
        'environment' => 'testing',
        'requested_at' => now(),
    ]);

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index'))
        ->assertInertia(fn ($page) => $page
            ->where('dashboard.kpis.business_events', 1)
            ->where('dashboard.kpis.http_requests', 2)
            ->where('dashboard.kpis.retries', 1)
        );
});

it('filters and paginates the activity log', function () {
    acMonitorLog(['customer_id' => 21, 'status' => 'failed', 'http_status' => 500, 'business_event' => 'cart_abandoned']);
    acMonitorLog(['customer_id' => 22]);

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index', [
            'tab' => 'logs',
            'view' => 'requests',
            'customer_id' => 21,
            'status' => 'failed',
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tab', 'logs')
            ->where('view', 'requests')
            ->has('logs.data', 1)
            ->where('logs.data.0.customer_id', 21)
        );
});

it('shows sanitized detail without executing html', function () {
    $log = acMonitorLog([
        'response_payload' => ['message' => '<script>alert(1)</script>'],
    ]);

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index', ['tab' => 'logs', 'log_id' => $log->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('selectedLog.id', $log->id)
            ->where('selectedLog.response_payload.message', '<script>alert(1)</script>')
        );
});

it('exports csv safely and requires permission', function () {
    acMonitorLog(['business_event' => '=CMD']);

    $this->actingAs(acMonitorAdmin(false))
        ->get(route('admin.active-campaign-monitor.export'))
        ->assertForbidden();

    $response = $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.export', ['period' => 'today']));

    $response->assertOk();
    expect($response->streamedContent())->toContain("'=CMD");
});

it('exposes catalog configuration and errors tabs', function () {
    acMonitorLog(['status' => 'failed', 'http_status' => 401, 'error_category' => 'auth_failed']);

    $admin = acMonitorAdmin();

    $this->actingAs($admin)
        ->get(route('admin.active-campaign-monitor.index', ['tab' => 'catalog']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('catalog')
            ->where('catalog.0.key', 'user_registered')
            ->where('catalog.0.tags', 'tag_registro_nuevo (default 3)')
        );

    $this->actingAs($admin)
        ->get(route('admin.active-campaign-monitor.index', ['tab' => 'configuration']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('configuration.host')
            ->missing('configuration.token')
        );

    $this->actingAs($admin)
        ->get(route('admin.active-campaign-monitor.index', ['tab' => 'errors']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('errors'));
});

it('defaults the bitácora to the events view and groups requests', function () {
    $log = acMonitorLog([
        'business_event' => 'cart_item_added',
        'operation_type' => 'contact_lookup',
        'customer_id' => 88,
        'entity_type' => 'laboratory_cart_item',
        'entity_id' => 12,
    ]);
    ActiveCampaignActivityLog::query()->create([
        'correlation_id' => $log->correlation_id,
        'event_id' => $log->event_id,
        'record_kind' => 'http_request',
        'business_event' => 'cart_item_added',
        'operation_type' => 'tag_add',
        'status' => 'successful',
        'http_status' => 201,
        'customer_id' => 88,
        'attempt' => 1,
        'environment' => 'testing',
        'requested_at' => now(),
    ]);

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index', ['tab' => 'logs']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('view', 'events')
            ->has('events.data', 1)
            ->where('events.data.0.business_event', 'cart_item_added')
            ->where('events.data.0.functional_name', 'Ítem agregado al carrito lab')
            ->where('events.data.0.request_count', 2)
            ->where('events.data.0.entity.label', 'Ítem de carrito lab #12')
            ->missing('logs.data')
        );
});

it('searches logs by customer name, email, phone and identifiers', function () {
    $user = User::factory()->withRegularCustomer()->withVerifiedPhone()->create([
        'name' => 'Guadalupe',
        'paternal_lastname' => 'Monitor',
        'maternal_lastname' => 'Bitacora',
        'email' => 'guadalupe.monitor@example.com',
        'phone' => '8188882211',
        'phone_country' => 'MX',
    ]);
    $customer = $user->customer;
    $customer->forceFill(['ac_contact_id' => 9090])->save();

    acMonitorLog([
        'customer_id' => $customer->id,
        'user_id' => $user->id,
        'ac_contact_id' => '9090',
        'cart_id' => 44,
        'purchase_id' => 77,
        'correlation_id' => 'corr-search-xyz',
        'tags' => ['19'],
        'business_event' => 'cart_item_added',
        'http_status' => 201,
    ]);
    acMonitorLog([
        'customer_id' => 999999,
        'business_event' => 'invoice_available',
        'requested_at' => now()->subDay(),
        'http_status' => 418,
    ]);

    $admin = acMonitorAdmin();

    foreach ([
        ['q' => 'Guadalupe Monitor'],
        ['q' => 'guadalupe.monitor@example.com'],
        ['q' => '8188882211'],
        ['q' => (string) $customer->id],
        ['q' => '9090'],
        ['q' => 'corr-search-xyz'],
        ['tag' => '19'],
        ['cart_id' => 44],
        ['purchase_id' => 77],
    ] as $query) {
        $this->actingAs($admin)
            ->get(route('admin.active-campaign-monitor.index', array_merge([
                'tab' => 'logs',
                'view' => 'requests',
            ], $query)))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->has('logs.data', 1)
                ->where('logs.data.0.customer_id', $customer->id)
                ->where('logs.data.0.party.status', 'cliente_identificado')
            );
    }
});

it('shows customer history from the bitácora', function () {
    $user = User::factory()->withRegularCustomer()->create([
        'name' => 'Historial',
        'paternal_lastname' => 'Cliente',
        'email' => 'historial.cliente@example.com',
    ]);

    acMonitorLog([
        'customer_id' => $user->customer->id,
        'user_id' => $user->id,
        'ac_contact_id' => '321',
        'business_event' => 'membership_activated',
        'tags' => ['21'],
    ]);

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index', [
            'tab' => 'logs',
            'customer_id' => $user->customer->id,
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('customerHistory.customer_id', $user->customer->id)
            ->where('customerHistory.totals.requests', 1)
            ->where('customerHistory.ac_contact_id', '321')
            ->has('customerHistory.tags_notice')
        );
});

it('does not present ambiguous entity placeholders', function () {
    acMonitorLog([
        'entity_type' => null,
        'entity_id' => null,
        'customer_id' => null,
        'origin' => 'http_client',
        'business_event' => 'admin_read',
    ]);

    $this->actingAs(acMonitorAdmin())
        ->get(route('admin.active-campaign-monitor.index', ['tab' => 'logs', 'view' => 'requests']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('logs.data.0.entity.label', 'Sin entidad relacionada')
            ->where('logs.data.0.party.status', 'evento_sin_cliente')
        );
});

it('backfills sibling context in dry-run without writing', function () {
    $withContext = acMonitorLog([
        'correlation_id' => 'corr-backfill-1',
        'customer_id' => 501,
        'user_id' => 601,
        'ac_contact_id' => '777',
        'entity_type' => 'laboratory_cart_item',
        'entity_id' => 9,
        'request_payload' => ['email' => 'p***@example.com', 'tag' => 19],
    ]);

    $orphan = ActiveCampaignActivityLog::query()->create([
        'correlation_id' => $withContext->correlation_id,
        'event_id' => $withContext->event_id,
        'record_kind' => 'http_request',
        'business_event' => 'cart_item_added',
        'operation_type' => 'tag_add',
        'status' => 'successful',
        'http_status' => 201,
        'attempt' => 1,
        'environment' => 'testing',
        'requested_at' => now(),
        'request_payload' => ['contactTag' => ['contact' => 777, 'tag' => 19]],
        'response_payload' => ['contactTag' => ['id' => 1]],
    ]);

    $result = app(ActiveCampaignMonitorBackfillService::class)->run(false, 5000);

    expect($result['identifiable'])->toBeGreaterThan(0)
        ->and($orphan->fresh()->customer_id)->toBeNull();

    $written = app(ActiveCampaignMonitorBackfillService::class)->run(true, 5000);

    expect($written['updated'])->toBeGreaterThan(0)
        ->and($orphan->fresh()->customer_id)->toBe(501)
        ->and($orphan->fresh()->user_id)->toBe(601)
        ->and($orphan->fresh()->request_payload['contactTag']['contact'])->toBe(777)
        ->and($orphan->fresh()->request_payload['contactTag']['tag'])->toBe(19);
});

it('refuses the backfill command in production', function () {
    $previous = app()->environment();
    $this->app['env'] = 'production';
    config(['app.env' => 'production']);

    try {
        $this->artisan('activecampaign:backfill-monitor-context', ['--dry-run' => true])
            ->assertFailed();
    } finally {
        $this->app['env'] = $previous;
        config(['app.env' => $previous]);
    }
});
