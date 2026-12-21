<?php

namespace App\Services\ActiveCampaign\Monitor;

use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use App\Support\ActiveCampaign\ActiveCampaignEventCatalog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ActiveCampaignMonitorQueryService
{
    public function timezone(): string
    {
        return (string) config('activecampaign_monitor.timezone', 'America/Mexico_City');
    }

    public function tablesReady(): bool
    {
        return Schema::hasTable('active_campaign_activity_logs')
            && Schema::hasTable('active_campaign_activity_events');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function dashboard(array $filters): array
    {
        [$from, $to] = $this->periodBounds($filters);
        $logs = $this->logQuery($filters)->whereBetween('requested_at', [$from, $to]);
        $events = ActiveCampaignActivityEvent::query()->whereBetween('started_at', [$from, $to]);
        $this->applyEventFilters($events, $filters);

        $http = (clone $logs)->where('record_kind', ActiveCampaignActivityLog::KIND_HTTP);
        $httpCount = (clone $http)->count();
        $success = (clone $http)->where('status', ActiveCampaignActivityLog::STATUS_SUCCESSFUL)->count();
        $failed = (clone $http)->where('status', ActiveCampaignActivityLog::STATUS_FAILED)->count();
        $skipped = (clone $logs)->where('record_kind', ActiveCampaignActivityLog::KIND_SKIPPED)->count();
        $pending = (clone $logs)->whereIn('status', [
            ActiveCampaignActivityLog::STATUS_PENDING,
            ActiveCampaignActivityLog::STATUS_PROCESSING,
            ActiveCampaignActivityLog::STATUS_RETRYING,
        ])->count();
        $retries = (clone $http)->where('attempt', '>', 1)->count();
        $uniqueContacts = (clone $http)->whereNotNull('ac_contact_id')->distinct('ac_contact_id')->count('ac_contact_id');
        $avg = (clone $http)->whereNotNull('duration_ms')->avg('duration_ms');
        $durations = (clone $http)->whereNotNull('duration_ms')->orderBy('duration_ms')->pluck('duration_ms');
        $p95 = $this->percentile($durations->all(), 95);

        $lastSuccess = (clone $http)->where('status', ActiveCampaignActivityLog::STATUS_SUCCESSFUL)->max('responded_at');
        $lastError = (clone $http)->where('status', ActiveCampaignActivityLog::STATUS_FAILED)->orderByDesc('requested_at')->first();

        return [
            'kpis' => [
                'business_events' => (clone $events)->count(),
                'http_requests' => $httpCount,
                'successful_requests' => $success,
                'failed_requests' => $failed,
                'skipped_operations' => $skipped,
                'pending_operations' => $pending,
                'retries' => $retries,
                'unique_contacts' => $uniqueContacts,
                'success_rate' => $httpCount > 0 ? round(($success / $httpCount) * 100, 1) : null,
                'avg_duration_ms' => $avg !== null ? (int) round((float) $avg) : null,
                'p95_duration_ms' => $p95,
                'last_success_at' => $this->presentTime($lastSuccess),
                'last_error_at' => $this->presentTime($lastError?->requested_at),
                'last_error_message' => $lastError?->error_message,
            ],
            'definitions' => [
                'business_events' => 'Eventos de negocio únicos (correlation_id), no solicitudes HTTP.',
                'http_requests' => 'Solicitudes HTTP realmente enviadas. Las omisiones no se cuentan aquí.',
                'retries' => 'Solicitudes HTTP con intento mayor a 1. No duplican eventos de negocio.',
                'success_rate' => 'Solicitudes HTTP exitosas / solicitudes HTTP enviadas.',
            ],
            'charts' => [
                'by_hour' => $this->groupCount($http, 'requested_at', 'hour'),
                'by_day' => $this->groupCount($http, 'requested_at', 'day'),
                'success_vs_failed' => [
                    ['label' => 'Exitosas', 'value' => $success],
                    ['label' => 'Fallidas', 'value' => $failed],
                ],
                'by_operation' => $this->topGroups($http, 'operation_type'),
                'by_event' => $this->topGroups($events, 'business_event'),
                'top_tags' => $this->topTags($http),
                'top_errors' => $this->topGroups((clone $http)->where('status', ActiveCampaignActivityLog::STATUS_FAILED), 'error_category'),
                'duration_trend' => $this->durationTrend($http),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateLogs(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        return $this->logQuery($filters)
            ->orderByDesc('requested_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentLog(ActiveCampaignActivityLog $log, bool $detail = false): array
    {
        $row = [
            'id' => $log->id,
            'requested_at' => $this->presentTime($log->requested_at),
            'business_event' => $log->business_event,
            'operation_type' => $log->operation_type,
            'entity' => trim(($log->entity_type ?: '—').' #'.($log->entity_id ?: '—')),
            'customer_id' => $log->customer_id,
            'user_id' => $log->user_id,
            'status' => $log->status,
            'http_status' => $log->http_status,
            'duration_ms' => $log->duration_ms,
            'correlation_id' => $log->correlation_id,
            'record_kind' => $log->record_kind,
            'skip_reason' => $log->skip_reason,
        ];

        if (! $detail) {
            return $row;
        }

        return array_merge($row, [
            'trigger_name' => $log->event?->trigger_name,
            'origin' => $log->origin,
            'purchase_id' => $log->purchase_id,
            'cart_id' => $log->cart_id,
            'dispatch_id' => $log->dispatch_id,
            'job_class' => $log->job_class,
            'job_uuid' => $log->job_uuid,
            'attempt' => $log->attempt,
            'environment' => $log->environment,
            'http_method' => $log->http_method,
            'endpoint' => $log->endpoint,
            'ac_contact_id' => $log->ac_contact_id,
            'tags' => $log->tags,
            'lists' => $log->lists,
            'custom_fields' => $log->custom_fields,
            'fields_sent' => $log->fields_sent,
            'request_payload' => $log->request_payload,
            'response_payload' => $log->response_payload,
            'result_classification' => $log->result_classification,
            'error_category' => $log->error_category,
            'error_message' => $log->error_message,
            'responded_at' => $this->presentTime($log->responded_at),
            'payload_notice' => 'El payload mostrado está sanitizado y puede omitir campos por privacidad. No representa necesariamente el contenido completo transmitido.',
            'links' => $this->links($log),
            'related' => $this->related($log),
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function catalog(): array
    {
        $stats = [];
        if ($this->tablesReady()) {
            $stats = ActiveCampaignActivityEvent::query()
                ->select('business_event', DB::raw('COUNT(*) as executions'), DB::raw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as errors"), DB::raw('MAX(started_at) as last_seen'))
                ->groupBy('business_event')
                ->get()
                ->keyBy('business_event');
        }

        return array_map(function (array $event) use ($stats) {
            $observed = $stats[$event['key']] ?? null;

            return array_merge($event, [
                'observed_executions' => (int) ($observed->executions ?? 0),
                'observed_errors' => (int) ($observed->errors ?? 0),
                'last_observed_at' => $this->presentTime($observed->last_seen ?? null),
                'activity_note' => ((int) ($observed->executions ?? 0)) === 0
                    ? 'Sin registros en la bitácora nueva; eso no implica que el evento esté inactivo.'
                    : null,
            ]);
        }, ActiveCampaignEventCatalog::all());
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function errors(array $filters): array
    {
        [$from, $to] = $this->periodBounds($filters);

        $rows = $this->logQuery($filters)
            ->whereBetween('requested_at', [$from, $to])
            ->where(function (Builder $query) {
                $query->where('status', ActiveCampaignActivityLog::STATUS_FAILED)
                    ->orWhere('status', ActiveCampaignActivityLog::STATUS_UNCERTAIN)
                    ->orWhere('status', ActiveCampaignActivityLog::STATUS_RETRYING);
            })
            ->select([
                'error_category',
                'operation_type',
                DB::raw('COUNT(*) as occurrences'),
                DB::raw('MIN(requested_at) as first_seen'),
                DB::raw('MAX(requested_at) as last_seen'),
                DB::raw('GROUP_CONCAT(DISTINCT business_event) as events'),
                DB::raw('COUNT(DISTINCT customer_id) as customers'),
                DB::raw('MAX(id) as sample_id'),
            ])
            ->groupBy('error_category', 'operation_type')
            ->orderByDesc('occurrences')
            ->limit(100)
            ->get();

        return $rows->map(fn ($row) => [
            'error_category' => $row->error_category ?: 'unknown',
            'operation_type' => $row->operation_type,
            'occurrences' => (int) $row->occurrences,
            'first_seen' => $this->presentTime($row->first_seen),
            'last_seen' => $this->presentTime($row->last_seen),
            'events' => $row->events,
            'customers' => (int) $row->customers,
            'sample_id' => (int) $row->sample_id,
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function configuration(): array
    {
        $endpoint = (string) config('services.activecampaign.endpoint', '');
        $host = parse_url($endpoint, PHP_URL_HOST) ?: $endpoint;

        return [
            'integration_enabled' => (bool) config('services.activecampaign.enabled', true),
            'environment' => app()->environment(),
            'host' => $host !== '' ? $host : null,
            'queue' => config('services.activecampaign.queue'),
            'retries' => ['tries' => 5, 'backoff_seconds' => 60, 'timeout_seconds' => 120],
            'timeouts' => 'El cliente HTTP actual no define timeout explícito; usa el default de Laravel HTTP.',
            'abandoned_carts' => [
                'legacy_enabled' => (bool) config('services.activecampaign.tag_abandoned_carts_enabled', true),
                'legacy_minutes' => (int) config('services.activecampaign.cart_abandoned_minutes', 60),
                'detector_minutes' => (int) config('carts.abandoned_after_minutes', 30),
                'outbox_enabled' => (bool) config('services.activecampaign.cart_outbox_enabled', false),
                'tag_remove_enabled' => (bool) config('services.activecampaign.cart_tag_remove_enabled', false),
                'site_events_enabled' => (bool) config('services.activecampaign.cart_site_events_enabled', false),
            ],
            'coupons_enabled' => (bool) config('services.activecampaign.coupons_enabled', true),
            'coupons_expiring_enabled' => (bool) config('services.activecampaign.coupons_expiring_enabled', false),
            'monitor_enabled' => (bool) config('activecampaign_monitor.enabled', true),
            'retention_detail_days' => (int) config('activecampaign_monitor.retention_detail_days', 90),
            'retention_metrics_days' => (int) config('activecampaign_monitor.retention_metrics_days', 365),
            'coverage' => 'Cliente HTTP central de ActiveCampaignService + trackcmp + omisiones de outbox/jobs condicionados.',
            'capture_started_at' => config('activecampaign_monitor.capture_started_at')
                ?: ($this->tablesReady()
                    ? optional(ActiveCampaignActivityLog::query()->orderBy('id')->value('requested_at'))?->toIso8601String()
                    : null),
            'credentials_present' => filled(config('services.activecampaign.token')),
            'coverage_gap' => ActiveCampaignActivityRecorder::hasCoverageGap(),
            'has_synthetic_preview' => $this->tablesReady()
                && ActiveCampaignActivityLog::query()->where('origin', 'synthetic_preview')->exists(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function logQuery(array $filters): Builder
    {
        [$from, $to] = $this->periodBounds($filters);

        return ActiveCampaignActivityLog::query()
            ->when(! empty($filters['q']), function (Builder $query) use ($filters) {
                $q = '%'.$filters['q'].'%';
                $query->where(function (Builder $inner) use ($q, $filters) {
                    $inner->where('correlation_id', 'like', $q)
                        ->orWhere('business_event', 'like', $q)
                        ->orWhere('operation_type', 'like', $q)
                        ->orWhere('job_class', 'like', $q)
                        ->orWhere('ac_contact_id', 'like', $q)
                        ->orWhere('skip_reason', 'like', $q)
                        ->orWhere('tags', 'like', $q);
                    if (ctype_digit((string) $filters['q'])) {
                        $id = (int) $filters['q'];
                        $inner->orWhere('customer_id', $id)
                            ->orWhere('user_id', $id)
                            ->orWhere('purchase_id', $id)
                            ->orWhere('cart_id', $id)
                            ->orWhere('http_status', $id);
                    }
                });
            })
            ->when(! empty($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['event']), fn (Builder $query) => $query->where('business_event', $filters['event']))
            ->when(! empty($filters['operation']), fn (Builder $query) => $query->where('operation_type', $filters['operation']))
            ->when(! empty($filters['environment']), fn (Builder $query) => $query->where('environment', $filters['environment']))
            ->when(! empty($filters['http_status']), fn (Builder $query) => $query->where('http_status', (int) $filters['http_status']))
            ->when(! empty($filters['correlation_id']), fn (Builder $query) => $query->where('correlation_id', $filters['correlation_id']))
            ->when(! empty($filters['customer_id']), fn (Builder $query) => $query->where('customer_id', (int) $filters['customer_id']))
            ->when(! empty($filters['user_id']), fn (Builder $query) => $query->where('user_id', (int) $filters['user_id']))
            ->when(! empty($filters['purchase_id']), fn (Builder $query) => $query->where('purchase_id', (int) $filters['purchase_id']))
            ->when(! empty($filters['cart_id']), fn (Builder $query) => $query->where('cart_id', (int) $filters['cart_id']))
            ->when(! empty($filters['ac_contact_id']), fn (Builder $query) => $query->where('ac_contact_id', $filters['ac_contact_id']))
            ->when(! empty($filters['tag']), fn (Builder $query) => $query->where('tags', 'like', '%'.$filters['tag'].'%'))
            ->when(! empty($filters['job']), fn (Builder $query) => $query->where('job_class', 'like', '%'.$filters['job'].'%'))
            ->whereBetween('requested_at', [$from, $to]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{0: Carbon, 1: Carbon}
     */
    public function periodBounds(array $filters): array
    {
        $tz = $this->timezone();
        $preset = $filters['period'] ?? 'today';
        $now = Carbon::now($tz);

        [$from, $to] = match ($preset) {
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            '30d' => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
            'custom' => [
                Carbon::parse(($filters['from'] ?? $now->toDateString()).' 00:00:00', $tz),
                Carbon::parse(($filters['to'] ?? $now->toDateString()).' 23:59:59', $tz),
            ],
            default => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
        };

        return [$from->clone()->utc(), $to->clone()->utc()];
    }

    public function presentTime(mixed $value): ?string
    {
        if (! $value) {
            return null;
        }

        return Carbon::parse($value)->timezone($this->timezone())->format('Y-m-d H:i:s');
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function applyEventFilters(Builder $events, array $filters): void
    {
        $events
            ->when(! empty($filters['event']), fn (Builder $query) => $query->where('business_event', $filters['event']))
            ->when(! empty($filters['status']), fn (Builder $query) => $query->where('status', $filters['status']))
            ->when(! empty($filters['environment']), fn (Builder $query) => $query->where('environment', $filters['environment']));
    }

    /**
     * @param  list<int|string>  $values
     */
    private function percentile(array $values, int $percentile): ?int
    {
        $values = array_values(array_filter($values, fn ($v) => $v !== null));
        if ($values === []) {
            return null;
        }

        sort($values);
        $index = (int) ceil(($percentile / 100) * count($values)) - 1;

        return (int) $values[max(0, $index)];
    }

    private function groupCount(Builder $query, string $column, string $grain): array
    {
        $format = $grain === 'hour' ? 'Y-m-d H:00' : 'Y-m-d';
        $buckets = [];

        (clone $query)->orderBy($column)->pluck($column)->each(function ($value) use (&$buckets, $format) {
            if (! $value) {
                return;
            }
            $label = Carbon::parse($value)->timezone($this->timezone())->format($format);
            $buckets[$label] = ($buckets[$label] ?? 0) + 1;
        });

        return collect($buckets)->map(fn ($value, $label) => ['label' => $label, 'value' => $value])->values()->all();
    }

    private function topGroups(Builder $query, string $column): array
    {
        return (clone $query)
            ->select($column.' as label', DB::raw('COUNT(*) as value'))
            ->whereNotNull($column)
            ->groupBy($column)
            ->orderByDesc('value')
            ->limit(8)
            ->get()
            ->map(fn ($row) => ['label' => $row->label ?: '—', 'value' => (int) $row->value])
            ->all();
    }

    private function topTags(Builder $query): array
    {
        $counts = [];
        (clone $query)->whereNotNull('tags')->limit(2000)->pluck('tags')->each(function ($tags) use (&$counts) {
            foreach ((array) $tags as $tag) {
                $key = (string) $tag;
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        });
        arsort($counts);

        return collect($counts)->take(8)->map(fn ($value, $label) => ['label' => (string) $label, 'value' => $value])->values()->all();
    }

    private function durationTrend(Builder $query): array
    {
        $buckets = [];
        (clone $query)->whereNotNull('duration_ms')->get(['requested_at', 'duration_ms'])->each(function ($row) use (&$buckets) {
            $label = Carbon::parse($row->requested_at)->timezone($this->timezone())->format('Y-m-d');
            $buckets[$label]['sum'] = ($buckets[$label]['sum'] ?? 0) + (int) $row->duration_ms;
            $buckets[$label]['count'] = ($buckets[$label]['count'] ?? 0) + 1;
        });

        return collect($buckets)->map(fn ($item, $label) => [
            'label' => $label,
            'value' => (int) round($item['sum'] / max(1, $item['count'])),
        ])->values()->all();
    }

    /**
     * @return array<string, string|null>
     */
    private function links(ActiveCampaignActivityLog $log): array
    {
        return [
            'customer' => $log->customer_id ? route('admin.customers.show', $log->customer_id) : null,
            'user' => $log->user_id ? route('admin.users.show', $log->user_id) : null,
            'purchase' => $log->purchase_id ? route('admin.laboratory-purchases.show', $log->purchase_id) : null,
            'cart' => $log->cart_id ? route('admin.carts.show', $log->cart_id) : null,
            'job' => route('admin.activecampaign-jobs.index', array_filter(['dispatch_id' => $log->dispatch_id])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function related(ActiveCampaignActivityLog $log): array
    {
        $siblings = ActiveCampaignActivityLog::query()
            ->where('correlation_id', $log->correlation_id)
            ->orderBy('id')
            ->get()
            ->map(fn (ActiveCampaignActivityLog $item) => [
                'id' => $item->id,
                'kind' => $item->record_kind,
                'operation' => $item->operation_type,
                'status' => $item->status,
                'attempt' => $item->attempt,
                'http_status' => $item->http_status,
                'requested_at' => $this->presentTime($item->requested_at),
            ]);

        return [
            'event' => $log->event ? [
                'id' => $log->event->id,
                'business_event' => $log->event->business_event,
                'status' => $log->event->status,
                'attempts' => $log->event->attempts,
            ] : null,
            'timeline' => $siblings,
        ];
    }
}
