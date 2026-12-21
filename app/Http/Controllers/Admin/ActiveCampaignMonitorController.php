<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActiveCampaignActivityLog;
use App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorQueryService;
use App\Services\ActiveCampaign\Monitor\ActiveCampaignPayloadSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ActiveCampaignMonitorController extends Controller
{
    public function index(Request $request, ActiveCampaignMonitorQueryService $query): Response
    {
        $this->authorizeMonitor($request);

        $filters = $this->filters($request);
        $tab = $filters['tab'];
        $tablesReady = $query->tablesReady();

        $payload = [
            'tab' => $tab,
            'filters' => $filters,
            'tablesReady' => $tablesReady,
            'timezone' => $query->timezone(),
            'dashboard' => null,
            'logs' => null,
            'events' => null,
            'catalog' => null,
            'errors' => null,
            'configuration' => null,
            'selectedLog' => null,
            'selectedEvent' => null,
            'customerHistory' => null,
            'view' => $filters['view'],
            'filterOptions' => $this->filterOptions(),
            'hasSyntheticPreview' => $tablesReady
                && \App\Models\ActiveCampaignActivityLog::query()->where('origin', 'synthetic_preview')->exists(),
        ];

        if (! $tablesReady) {
            $payload['configuration'] = $query->configuration();
            $payload['catalog'] = $query->catalog();

            return Inertia::render('Admin/ActiveCampaignMonitor', $payload);
        }

        $payload['dashboard'] = $tab === 'dashboard' ? $query->dashboard($filters) : null;
        if ($tab === 'logs') {
            if ($filters['view'] === 'requests') {
                $payload['logs'] = $query->paginateLogs($filters)->through(
                    fn (ActiveCampaignActivityLog $log) => $query->presentLog($log)
                );
            } else {
                $payload['events'] = $query->paginateEvents($filters)->through(
                    fn ($event) => $query->presentEvent($event)
                );
            }
        }
        $payload['catalog'] = $tab === 'catalog' ? $query->catalog() : null;
        $payload['errors'] = $tab === 'errors' ? $query->errors($filters) : null;
        $payload['configuration'] = $tab === 'configuration' ? $query->configuration() : null;

        if ($request->filled('log_id')) {
            $log = ActiveCampaignActivityLog::query()->with(['event', 'customer.user', 'user'])->find($request->integer('log_id'));
            $payload['selectedLog'] = $log ? $query->presentLog($log, true) : null;
        }

        if ($request->filled('event_id')) {
            $event = \App\Models\ActiveCampaignActivityEvent::query()
                ->with(['customer.user', 'user', 'logs'])
                ->find($request->integer('event_id'));
            $payload['selectedEvent'] = $event ? $query->presentEvent($event) : null;
        }

        if ($request->filled('customer_id')) {
            $payload['customerHistory'] = $query->customerHistory((int) $request->query('customer_id'), $filters);
        }

        return Inertia::render('Admin/ActiveCampaignMonitor', $payload);
    }

    public function export(Request $request, ActiveCampaignMonitorQueryService $query, ActiveCampaignPayloadSanitizer $sanitizer): StreamedResponse
    {
        $this->authorizeMonitor($request);

        $filters = $this->filters($request);
        $limit = (int) config('activecampaign_monitor.export_max_rows', 5000);

        Log::info('AC Monitor: exportación CSV', [
            'admin_id' => $request->user()?->administrator?->id,
            'filters' => $sanitizer->sanitize($filters, 2000),
        ]);

        $filename = 'activecampaign-monitor-'.now()->timezone($query->timezone())->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query, $filters, $limit) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'id', 'fecha', 'evento', 'operacion', 'estado', 'http', 'duracion_ms',
                'correlation_id', 'customer_id', 'user_id', 'purchase_id', 'cart_id',
                'contacto_ac', 'intento', 'motivo_omision',
            ]);

            $query->logQuery($filters)
                ->orderByDesc('id')
                ->limit($limit)
                ->cursor()
                ->each(function (ActiveCampaignActivityLog $log) use ($handle, $query) {
                    fputcsv($handle, array_map([$this, 'csvSafe'], [
                        $log->id,
                        $query->presentTime($log->requested_at),
                        $log->business_event,
                        $log->operation_type,
                        $log->status,
                        $log->http_status,
                        $log->duration_ms,
                        $log->correlation_id,
                        $log->customer_id,
                        $log->user_id,
                        $log->purchase_id,
                        $log->cart_id,
                        $log->ac_contact_id,
                        $log->attempt,
                        $log->skip_reason,
                    ]));
                });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function filters(Request $request): array
    {
        $tab = (string) $request->query('tab', 'dashboard');
        if (! in_array($tab, ['dashboard', 'logs', 'catalog', 'errors', 'configuration'], true)) {
            $tab = 'dashboard';
        }

        return [
            'tab' => $tab,
            'period' => (string) $request->query('period', 'today'),
            'from' => (string) $request->query('from', ''),
            'to' => (string) $request->query('to', ''),
            'status' => (string) $request->query('status', ''),
            'event' => (string) $request->query('event', ''),
            'operation' => (string) $request->query('operation', ''),
            'environment' => (string) $request->query('environment', ''),
            'q' => trim((string) $request->query('q', '')),
            'http_status' => (string) $request->query('http_status', ''),
            'correlation_id' => (string) $request->query('correlation_id', ''),
            'customer_id' => (string) $request->query('customer_id', ''),
            'user_id' => (string) $request->query('user_id', ''),
            'purchase_id' => (string) $request->query('purchase_id', ''),
            'cart_id' => (string) $request->query('cart_id', ''),
            'ac_contact_id' => (string) $request->query('ac_contact_id', ''),
            'tag' => (string) $request->query('tag', ''),
            'job' => (string) $request->query('job', ''),
            'log_id' => $request->query('log_id'),
            'event_id' => $request->query('event_id'),
            'view' => in_array($request->query('view'), ['events', 'requests'], true)
                ? (string) $request->query('view')
                : 'events',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function filterOptions(): array
    {
        return [
            'periods' => [
                ['value' => 'today', 'label' => 'Hoy'],
                ['value' => 'yesterday', 'label' => 'Ayer'],
                ['value' => '7d', 'label' => 'Últimos 7 días'],
                ['value' => '30d', 'label' => 'Últimos 30 días'],
                ['value' => 'custom', 'label' => 'Personalizado'],
            ],
            'statuses' => ['pending', 'processing', 'successful', 'failed', 'skipped', 'retrying', 'uncertain'],
        ];
    }

    private function authorizeMonitor(Request $request): void
    {
        $administrator = $request->user()?->administrator;
        abort_unless($administrator && $this->hasPermission($administrator, 'activecampaign.manage'), 403);
    }

    private function hasPermission(mixed $administrator, string $permission): bool
    {
        try {
            return $administrator->hasPermissionTo($permission);
        } catch (PermissionDoesNotExist) {
            return false;
        }
    }

    private function csvSafe(mixed $value): string
    {
        $text = (string) ($value ?? '');
        if ($text !== '' && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$text;
        }

        return $text;
    }
}
