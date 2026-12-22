<?php

namespace App\Services\ActiveCampaign\Monitor;

use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use App\Models\Customer;
use App\Support\ActiveCampaign\ActiveCampaignEventCatalog;
use App\Support\Database\PersonNameSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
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
            ->with(['customer.user', 'user', 'event'])
            ->orderByDesc('requested_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginateEvents(array $filters, int $perPage = 25): LengthAwarePaginator
    {
        [$from, $to] = $this->periodBounds($filters);

        $query = ActiveCampaignActivityEvent::query()
            ->with([
                'customer.user',
                'user',
                'logs' => fn ($logs) => $logs->orderBy('id'),
            ])
            ->whereBetween('started_at', [$from, $to])
            ->when(! empty($filters['event']), fn (Builder $inner) => $inner->where('business_event', $filters['event']))
            ->when(! empty($filters['status']), fn (Builder $inner) => $inner->where('status', $filters['status']))
            ->when(! empty($filters['environment']), fn (Builder $inner) => $inner->where('environment', $filters['environment']))
            ->when(! empty($filters['customer_id']), fn (Builder $inner) => $inner->where('customer_id', (int) $filters['customer_id']))
            ->when(! empty($filters['user_id']), fn (Builder $inner) => $inner->where('user_id', (int) $filters['user_id']))
            ->when(! empty($filters['purchase_id']), fn (Builder $inner) => $inner->where('purchase_id', (int) $filters['purchase_id']))
            ->when(! empty($filters['cart_id']), fn (Builder $inner) => $inner->where('cart_id', (int) $filters['cart_id']))
            ->when(! empty($filters['correlation_id']), fn (Builder $inner) => $inner->where('correlation_id', $filters['correlation_id']));

        $this->applyPartySearch($query, $filters, 'events');

        return $query
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @return array<string, mixed>
     */
    public function presentLog(ActiveCampaignActivityLog $log, bool $detail = false): array
    {
        if (! $log->relationLoaded('customer')) {
            $log->loadMissing(['customer.user', 'user', 'event']);
        }

        $row = [
            'id' => $log->id,
            'requested_at' => $this->presentTime($log->requested_at),
            'business_event' => $log->business_event,
            'functional_name' => ActiveCampaignEventCatalog::functionalName((string) $log->business_event),
            'operation_type' => $log->operation_type,
            'entity' => $this->presentEntity($log->entity_type, $log->entity_id),
            'party' => $this->presentParty($log->customer, $log->user, $log->customer_id, $log->user_id, $log->ac_contact_id, $log->origin),
            'customer_id' => $log->customer_id,
            'user_id' => $log->user_id,
            'status' => $log->status,
            'http_status' => $log->http_status,
            'duration_ms' => $log->duration_ms,
            'correlation_id' => $log->correlation_id,
            'record_kind' => $log->record_kind,
            'skip_reason' => $log->skip_reason,
            'ac_contact_id' => $log->ac_contact_id,
            'tags' => $log->tags,
        ];

        if (! $detail) {
            return $row;
        }

        $sanitizer = app(ActiveCampaignPayloadSanitizer::class);
        $user = $log->customer?->user ?? $log->user;

        return array_merge($row, [
            'trigger_name' => $log->event?->trigger_name,
            'origin' => $log->origin,
            'purchase_id' => $log->purchase_id,
            'purchase_type' => $log->entity_type && str_contains((string) $log->entity_type, 'purchase') ? $log->entity_type : null,
            'cart_id' => $log->cart_id,
            'dispatch_id' => $log->dispatch_id,
            'job_class' => $log->job_class,
            'job_uuid' => $log->job_uuid,
            'attempt' => $log->attempt,
            'environment' => $log->environment,
            'http_method' => $log->http_method,
            'endpoint' => $log->endpoint,
            'email_masked' => $sanitizer->maskEmail($user?->email),
            'phone_masked' => $user?->phone ? $this->maskPhone((string) $user->phone) : null,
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
            'tags_notice' => 'Las etiquetas observadas son históricas de FAMEDIC. No representan el estado actual del contacto en ActiveCampaign.',
            'links' => $this->links($log),
            'related' => $this->related($log),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function presentEvent(ActiveCampaignActivityEvent $event): array
    {
        $logs = $event->relationLoaded('logs') ? $event->logs : $event->logs()->orderBy('id')->get();
        $httpLogs = $logs->where('record_kind', ActiveCampaignActivityLog::KIND_HTTP);
        $contactId = $logs->first(fn ($log) => filled($log->ac_contact_id))?->ac_contact_id;

        return [
            'id' => $event->id,
            'correlation_id' => $event->correlation_id,
            'business_event' => $event->business_event,
            'functional_name' => ActiveCampaignEventCatalog::functionalName((string) $event->business_event),
            'trigger_name' => $event->trigger_name,
            'entity' => $this->presentEntity($event->entity_type, $event->entity_id),
            'party' => $this->presentParty($event->customer, $event->user, $event->customer_id, $event->user_id, $contactId, $event->origin),
            'status' => $event->status,
            'request_count' => $logs->count(),
            'http_count' => $httpLogs->count(),
            'duration_ms' => (int) $httpLogs->sum('duration_ms'),
            'duration_definition' => 'Suma de duration_ms de las solicitudes HTTP del evento.',
            'started_at' => $this->presentTime($event->started_at),
            'ac_contact_id' => $contactId,
            'customer_id' => $event->customer_id,
            'logs' => $logs->map(fn (ActiveCampaignActivityLog $log) => $this->presentLog($log))->values()->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>|null
     */
    public function customerHistory(int $customerId, array $filters): ?array
    {
        $customer = Customer::query()->with('user')->find($customerId);
        if (! $customer) {
            return null;
        }

        $logs = $this->logQuery(array_merge($filters, ['customer_id' => $customerId, 'q' => '']))
            ->with(['customer.user', 'user'])
            ->orderByDesc('requested_at')
            ->limit(100)
            ->get();

        $http = $logs->where('record_kind', ActiveCampaignActivityLog::KIND_HTTP);
        $tags = [];
        foreach ($logs as $log) {
            foreach ((array) $log->tags as $tag) {
                $tags[] = (string) $tag;
            }
        }

        return [
            'customer_id' => $customer->id,
            'party' => $this->presentParty($customer, $customer->user, $customer->id, $customer->user_id, $logs->first()?->ac_contact_id, 'customer_history'),
            'totals' => [
                'events' => $logs->pluck('event_id')->filter()->unique()->count(),
                'requests' => $http->count(),
                'successful' => $http->where('status', ActiveCampaignActivityLog::STATUS_SUCCESSFUL)->count(),
                'failed' => $http->where('status', ActiveCampaignActivityLog::STATUS_FAILED)->count(),
            ],
            'last_activity_at' => $this->presentTime($logs->first()?->requested_at),
            'ac_contact_id' => $logs->first(fn ($log) => filled($log->ac_contact_id))?->ac_contact_id
                ?: ($customer->ac_contact_id ? (string) $customer->ac_contact_id : null),
            'tags_observed' => array_values(array_unique($tags)),
            'tags_notice' => 'Etiquetas enviadas o quitadas por FAMEDIC en el periodo. No equivalen al estado actual en ActiveCampaign.',
            'entries' => $logs->map(fn (ActiveCampaignActivityLog $log) => $this->presentLog($log))->values()->all(),
        ];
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
                $this->applyIdentifierSearch($query, (string) $filters['q']);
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
     * @param  array<string, mixed>  $filters
     */
    private function applyPartySearch(Builder $query, array $filters, string $context): void
    {
        if (empty($filters['q']) && empty($filters['ac_contact_id']) && empty($filters['tag'])) {
            return;
        }

        if (! empty($filters['q'])) {
            if ($context === 'events') {
                $this->applyEventSearch($query, (string) $filters['q']);
            } else {
                $this->applyIdentifierSearch($query, (string) $filters['q']);
            }
        }

        if ($context === 'events' && ! empty($filters['ac_contact_id'])) {
            $query->whereHas('logs', fn (Builder $logs) => $logs->where('ac_contact_id', $filters['ac_contact_id']));
        }

        if ($context === 'events' && ! empty($filters['tag'])) {
            $query->whereHas('logs', fn (Builder $logs) => $logs->where('tags', 'like', '%'.$filters['tag'].'%'));
        }
    }

    private function applyEventSearch(Builder $query, string $search): void
    {
        $search = trim($search);
        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';
        $digits = preg_replace('/\D+/', '', $search) ?? '';

        $query->where(function (Builder $inner) use ($like, $search, $digits) {
            $inner->where('correlation_id', 'like', $like)
                ->orWhere('business_event', 'like', $like)
                ->orWhere('job_class', 'like', $like)
                ->orWhere('trigger_name', 'like', $like)
                ->orWhereHas('customer.user', function (Builder $userQuery) use ($search) {
                    PersonNameSearch::apply($userQuery, $search, 'users', ['email', 'phone']);
                })
                ->orWhereHas('user', function (Builder $userQuery) use ($search) {
                    PersonNameSearch::apply($userQuery, $search, 'users', ['email', 'phone']);
                })
                ->orWhereHas('logs', function (Builder $logs) use ($like) {
                    $logs->where('ac_contact_id', 'like', $like)
                        ->orWhere('tags', 'like', $like)
                        ->orWhere('operation_type', 'like', $like);
                });

            if (ctype_digit($search)) {
                $id = (int) $search;
                $inner->orWhere('customer_id', $id)
                    ->orWhere('user_id', $id)
                    ->orWhere('purchase_id', $id)
                    ->orWhere('cart_id', $id)
                    ->orWhere('entity_id', $id);
            }

            if (strlen($digits) >= 4) {
                $inner->orWhereHas('customer.user', fn (Builder $userQuery) => $userQuery->where('phone', 'like', '%'.$digits.'%'));
            }
        });
    }

    private function applyIdentifierSearch(Builder $query, string $search): void
    {
        $search = trim($search);
        if ($search === '') {
            return;
        }

        $like = '%'.$search.'%';
        $digits = preg_replace('/\D+/', '', $search) ?? '';

        $query->where(function (Builder $inner) use ($like, $search, $digits) {
            $inner->where('correlation_id', 'like', $like)
                ->orWhere('business_event', 'like', $like)
                ->orWhere('operation_type', 'like', $like)
                ->orWhere('job_class', 'like', $like)
                ->orWhere('ac_contact_id', 'like', $like)
                ->orWhere('skip_reason', 'like', $like)
                ->orWhere('tags', 'like', $like)
                ->orWhereHas('customer.user', function (Builder $userQuery) use ($search) {
                    PersonNameSearch::apply($userQuery, $search, 'users', ['email', 'phone']);
                })
                ->orWhereHas('user', function (Builder $userQuery) use ($search) {
                    PersonNameSearch::apply($userQuery, $search, 'users', ['email', 'phone']);
                });

            if (ctype_digit($search)) {
                $id = (int) $search;
                $inner->orWhere('customer_id', $id)
                    ->orWhere('user_id', $id)
                    ->orWhere('purchase_id', $id)
                    ->orWhere('cart_id', $id)
                    ->orWhere('entity_id', $id)
                    ->orWhere('http_status', $id);
            }

            if (strlen($digits) >= 4) {
                $inner->orWhereHas('customer.user', fn (Builder $userQuery) => $userQuery->where('phone', 'like', '%'.$digits.'%'))
                    ->orWhereHas('user', fn (Builder $userQuery) => $userQuery->where('phone', 'like', '%'.$digits.'%'));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function presentParty(
        mixed $customer,
        mixed $user,
        ?int $customerId,
        ?int $userId,
        ?string $acContactId,
        ?string $origin,
    ): array {
        $resolvedUser = $customer?->user ?? $user;
        $sanitizer = app(ActiveCampaignPayloadSanitizer::class);

        if ($customerId || $resolvedUser || $userId) {
            $status = 'cliente_identificado';
            $label = $customerId ? 'Cliente identificado' : 'Usuario identificado';
        } elseif ($acContactId) {
            $status = 'contacto_externo';
            $label = 'Contacto externo identificado';
        } elseif (in_array($origin, ['admin_read', 'http_client'], true)) {
            $status = 'evento_sin_cliente';
            $label = 'Evento sin cliente';
        } elseif (in_array($origin, ['queue_job', 'web_request', 'integration', 'track_event'], true)) {
            $status = 'identificacion_pendiente';
            $label = 'Identificación pendiente';
        } else {
            $status = 'historico_sin_contexto';
            $label = 'Información histórica no disponible';
        }

        return [
            'status' => $status,
            'label' => $label,
            'name' => $resolvedUser?->full_name,
            'email_masked' => $sanitizer->maskEmail($resolvedUser?->email),
            'customer_id' => $customerId,
            'user_id' => $userId,
            'ac_contact_id' => $acContactId,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentEntity(?string $type, mixed $id): array
    {
        if (! $type && ! $id) {
            return [
                'label' => 'Sin entidad relacionada',
                'type' => null,
                'id' => null,
            ];
        }

        $labels = [
            'laboratory_cart_item' => 'Ítem de carrito lab',
            'laboratory_purchase' => 'Compra de laboratorio',
            'online_pharmacy_purchase' => 'Compra de farmacia',
            'medical_attention_subscription' => 'Membresía',
            'invoice' => 'Factura',
            'contact' => 'Paciente',
            'customer' => 'Cliente',
            'user' => 'Usuario',
            'cart' => 'Carrito',
            'laboratory_appointment' => 'Cita',
            'laboratory_notification' => 'Notificación lab',
        ];

        $typeLabel = $labels[$type] ?? ($type ?: 'Entidad');

        return [
            'label' => $id ? $typeLabel.' #'.$id : $typeLabel,
            'type' => $type,
            'id' => $id,
        ];
    }

    private function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return $digits === '' ? '[masked]' : '***'.substr($digits, -2);
    }

    /**
     * @return array<string, string|null>
     */
    private function links(ActiveCampaignActivityLog $log): array
    {
        $purchaseRoute = match ($log->entity_type) {
            'online_pharmacy_purchase' => 'admin.online-pharmacy-purchases.show',
            default => 'admin.laboratory-purchases.show',
        };

        return [
            'customer' => $this->safeRoute('admin.customers.show', $log->customer_id),
            'user' => $this->safeRoute('admin.users.show', $log->user_id),
            'purchase' => $log->purchase_id ? $this->safeRoute($purchaseRoute, $log->purchase_id) : null,
            'cart' => $this->safeRoute('admin.carts.show', $log->cart_id),
            'job' => $this->safeRoute('admin.activecampaign-jobs.index', array_filter(['dispatch_id' => $log->dispatch_id])),
            'monitor_history' => $log->customer_id
                ? $this->safeRoute('admin.active-campaign-monitor.index', [
                    'tab' => 'logs',
                    'view' => 'events',
                    'customer_id' => $log->customer_id,
                    'period' => '30d',
                ])
                : null,
        ];
    }

    private function safeRoute(string $name, mixed $params = null): ?string
    {
        if (! Route::has($name)) {
            return null;
        }

        if ($params === null || $params === '') {
            return null;
        }

        if ($params === []) {
            return route($name);
        }

        return route($name, $params);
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
