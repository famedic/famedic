<?php

use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use App\Models\User;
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
            'customer_id' => 21,
            'status' => 'failed',
        ]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('tab', 'logs')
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
