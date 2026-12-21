<?php

namespace App\Services\ActiveCampaign\Monitor;

use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class ActiveCampaignActivityRecorder
{
    private static bool $coverageGap = false;

    public function __construct(
        private ActiveCampaignMonitorContext $context,
        private ActiveCampaignPayloadSanitizer $sanitizer,
    ) {
    }

    public function enabled(): bool
    {
        return (bool) config('activecampaign_monitor.enabled', true);
    }

    public static function hasCoverageGap(): bool
    {
        return self::$coverageGap;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function startEvent(array $attributes = []): ?ActiveCampaignActivityEvent
    {
        return $this->safe(function () use ($attributes) {
            $ctx = array_merge($this->context->current(), $attributes);
            $correlationId = (string) ($ctx['correlation_id'] ?? Str::uuid());

            $event = ActiveCampaignActivityEvent::query()->firstOrNew(['correlation_id' => $correlationId]);
            $event->fill([
                'business_event' => (string) ($ctx['business_event'] ?? $event->business_event ?? 'unspecified'),
                'trigger_name' => $ctx['trigger_name'] ?? $event->trigger_name,
                'origin' => $ctx['origin'] ?? $event->origin,
                'entity_type' => $ctx['entity_type'] ?? $event->entity_type,
                'entity_id' => $ctx['entity_id'] ?? $event->entity_id,
                'user_id' => $ctx['user_id'] ?? $event->user_id,
                'customer_id' => $ctx['customer_id'] ?? $event->customer_id,
                'purchase_id' => $ctx['purchase_id'] ?? $event->purchase_id,
                'cart_id' => $ctx['cart_id'] ?? $event->cart_id,
                'dispatch_id' => $ctx['dispatch_id'] ?? $event->dispatch_id,
                'job_class' => $ctx['job_class'] ?? $event->job_class,
                'job_uuid' => $ctx['job_uuid'] ?? $event->job_uuid,
                'attempts' => (int) ($ctx['attempt'] ?? $event->attempts ?? 1),
                'status' => $attributes['status'] ?? ActiveCampaignActivityEvent::STATUS_PROCESSING,
                'environment' => app()->environment(),
                'skip_reason' => $ctx['skip_reason'] ?? $event->skip_reason,
                'started_at' => $event->started_at ?? now(),
            ]);
            $event->save();

            return $event;
        });
    }

    public function finishEvent(?string $status = null): void
    {
        $this->safe(function () use ($status) {
            $ctx = $this->context->current();
            $event = ActiveCampaignActivityEvent::query()
                ->where('correlation_id', $ctx['correlation_id'] ?? '')
                ->first();

            if (! $event) {
                return null;
            }

            $event->status = $status ?? $this->deriveEventStatus($event);
            $event->finished_at = now();
            $event->save();

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function recordHttp(
        string $method,
        string $endpoint,
        mixed $payload,
        ?int $httpStatus,
        mixed $response,
        ?int $durationMs,
        ?string $exceptionMessage = null,
        ?string $errorCategory = null,
    ): ?ActiveCampaignActivityLog {
        return $this->safe(function () use ($method, $endpoint, $payload, $httpStatus, $response, $durationMs, $exceptionMessage, $errorCategory) {
            $this->enrichContextFromHttp($payload, $response);
            $ctx = $this->context->current();
            $event = $this->startEvent();
            $sanitizedRequest = $this->sanitizer->sanitize($payload, (int) config('activecampaign_monitor.payload_max_bytes', 8192));
            $sanitizedResponse = $this->sanitizer->sanitize($response, (int) config('activecampaign_monitor.response_max_bytes', 8192));
            $meta = $this->sanitizer->extractMetadata(is_array($payload) ? $payload : []);
            $classification = $this->classify($httpStatus, $response, $exceptionMessage, $errorCategory);
            $status = $this->statusFromClassification($classification, $httpStatus, $exceptionMessage);
            $contactId = $ctx['ac_contact_id'] ?? $meta['contact_id'] ?? $this->contactIdFromResponse($response);

            return ActiveCampaignActivityLog::query()->create([
                'correlation_id' => $ctx['correlation_id'],
                'event_id' => $event?->id,
                'record_kind' => ActiveCampaignActivityLog::KIND_HTTP,
                'business_event' => $ctx['business_event'] ?? $this->inferEventFromEndpoint($endpoint, $method),
                'operation_type' => $this->inferOperation($method, $endpoint),
                'origin' => $ctx['origin'] ?? 'http_client',
                'entity_type' => $ctx['entity_type'] ?? null,
                'entity_id' => $ctx['entity_id'] ?? null,
                'user_id' => $ctx['user_id'] ?? null,
                'customer_id' => $ctx['customer_id'] ?? null,
                'purchase_id' => $ctx['purchase_id'] ?? null,
                'cart_id' => $ctx['cart_id'] ?? null,
                'dispatch_id' => $ctx['dispatch_id'] ?? null,
                'job_class' => $ctx['job_class'] ?? null,
                'job_uuid' => $ctx['job_uuid'] ?? null,
                'attempt' => (int) ($ctx['attempt'] ?? 1),
                'environment' => app()->environment(),
                'http_method' => strtoupper($method),
                'endpoint' => $this->sanitizer->sanitizeUrl($endpoint),
                'ac_contact_id' => $contactId,
                'tags' => $meta['tags'],
                'lists' => $meta['lists'],
                'custom_fields' => $meta['custom_fields'],
                'fields_sent' => $meta['fields_sent'],
                'request_payload' => $sanitizedRequest,
                'http_status' => $httpStatus,
                'status' => $status,
                'result_classification' => $classification,
                'response_payload' => $sanitizedResponse,
                'duration_ms' => $durationMs,
                'error_category' => $errorCategory ?? $this->errorCategory($httpStatus, $exceptionMessage, $classification),
                'error_message' => $this->sanitizer->sanitizeExceptionMessage($exceptionMessage ?? $this->errorFromResponse($response, $httpStatus)),
                'requested_at' => now(),
                'responded_at' => now(),
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function recordSkipped(string $reason, array $attributes = []): ?ActiveCampaignActivityLog
    {
        return $this->safe(function () use ($reason, $attributes) {
            $ctx = array_merge($this->context->current(), $attributes);
            $event = $this->startEvent(array_merge($ctx, [
                'status' => ActiveCampaignActivityEvent::STATUS_SKIPPED,
                'skip_reason' => $reason,
            ]));

            $idempotency = $attributes['idempotency_key'] ?? ('skip:'.($ctx['correlation_id'] ?? Str::uuid()).':'.$reason);

            $existing = ActiveCampaignActivityLog::query()->where('idempotency_key', $idempotency)->first();
            if ($existing) {
                return $existing;
            }

            $log = ActiveCampaignActivityLog::query()->create([
                'correlation_id' => $ctx['correlation_id'] ?? (string) Str::uuid(),
                'event_id' => $event?->id,
                'record_kind' => ActiveCampaignActivityLog::KIND_SKIPPED,
                'business_event' => $ctx['business_event'] ?? 'unspecified',
                'operation_type' => $ctx['operation_type'] ?? 'skipped',
                'origin' => $ctx['origin'] ?? 'integration',
                'entity_type' => $ctx['entity_type'] ?? null,
                'entity_id' => $ctx['entity_id'] ?? null,
                'user_id' => $ctx['user_id'] ?? null,
                'customer_id' => $ctx['customer_id'] ?? null,
                'purchase_id' => $ctx['purchase_id'] ?? null,
                'cart_id' => $ctx['cart_id'] ?? null,
                'dispatch_id' => $ctx['dispatch_id'] ?? null,
                'job_class' => $ctx['job_class'] ?? null,
                'job_uuid' => $ctx['job_uuid'] ?? null,
                'attempt' => (int) ($ctx['attempt'] ?? 1),
                'environment' => app()->environment(),
                'status' => ActiveCampaignActivityLog::STATUS_SKIPPED,
                'result_classification' => 'skipped_by_rule',
                'skip_reason' => $reason,
                'idempotency_key' => $idempotency,
                'requested_at' => now(),
                'responded_at' => now(),
            ]);

            if ($event) {
                $event->status = ActiveCampaignActivityEvent::STATUS_SKIPPED;
                $event->skip_reason = $reason;
                $event->finished_at = now();
                $event->save();
            }

            return $log;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function recordPending(array $attributes = []): ?ActiveCampaignActivityLog
    {
        return $this->safe(function () use ($attributes) {
            $ctx = array_merge($this->context->current(), $attributes);
            $event = $this->startEvent(array_merge($ctx, [
                'status' => ActiveCampaignActivityEvent::STATUS_PENDING,
            ]));

            return ActiveCampaignActivityLog::query()->create([
                'correlation_id' => $ctx['correlation_id'] ?? (string) Str::uuid(),
                'event_id' => $event?->id,
                'record_kind' => ActiveCampaignActivityLog::KIND_PENDING,
                'business_event' => $ctx['business_event'] ?? 'unspecified',
                'operation_type' => $ctx['operation_type'] ?? 'queued',
                'origin' => $ctx['origin'] ?? 'queue',
                'entity_type' => $ctx['entity_type'] ?? null,
                'entity_id' => $ctx['entity_id'] ?? null,
                'user_id' => $ctx['user_id'] ?? null,
                'customer_id' => $ctx['customer_id'] ?? null,
                'purchase_id' => $ctx['purchase_id'] ?? null,
                'cart_id' => $ctx['cart_id'] ?? null,
                'dispatch_id' => $ctx['dispatch_id'] ?? null,
                'job_class' => $ctx['job_class'] ?? null,
                'job_uuid' => $ctx['job_uuid'] ?? null,
                'attempt' => (int) ($ctx['attempt'] ?? 1),
                'environment' => app()->environment(),
                'status' => ActiveCampaignActivityLog::STATUS_PENDING,
                'result_classification' => 'queued',
                'requested_at' => now(),
            ]);
        });
    }

    public function shouldLogRequest(string $method): bool
    {
        if (! $this->enabled() || ! $this->tablesReady()) {
            return false;
        }

        $method = strtoupper($method);
        if (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return true;
        }

        if ($this->context->hasContext()) {
            return true;
        }

        return (bool) config('activecampaign_monitor.log_reads_without_context', false);
    }

    /**
     * @template T
     * @param  callable(): T  $callback
     * @return T|null
     */
    private function safe(callable $callback): mixed
    {
        if (! $this->enabled() || ! $this->tablesReady()) {
            return null;
        }

        try {
            return $callback();
        } catch (Throwable $e) {
            self::$coverageGap = true;
            Log::warning('AC Monitor: fallo de bitácora (la integración original no se altera)', [
                'error' => $this->sanitizer->sanitizeExceptionMessage($e->getMessage()),
            ]);

            return null;
        }
    }

    private function tablesReady(): bool
    {
        try {
            return Schema::hasTable('active_campaign_activity_logs')
                && Schema::hasTable('active_campaign_activity_events');
        } catch (Throwable) {
            return false;
        }
    }

    private function deriveEventStatus(ActiveCampaignActivityEvent $event): string
    {
        $logs = $event->logs()->where('record_kind', ActiveCampaignActivityLog::KIND_HTTP)->get();

        if ($logs->isEmpty()) {
            return $event->status === ActiveCampaignActivityEvent::STATUS_SKIPPED
                ? ActiveCampaignActivityEvent::STATUS_SKIPPED
                : ActiveCampaignActivityEvent::STATUS_UNCERTAIN;
        }

        if ($logs->contains(fn ($log) => $log->status === ActiveCampaignActivityLog::STATUS_FAILED)) {
            return ActiveCampaignActivityEvent::STATUS_FAILED;
        }

        if ($logs->contains(fn ($log) => $log->status === ActiveCampaignActivityLog::STATUS_UNCERTAIN)) {
            return ActiveCampaignActivityEvent::STATUS_UNCERTAIN;
        }

        return ActiveCampaignActivityEvent::STATUS_SUCCESSFUL;
    }

    private function classify(?int $httpStatus, mixed $response, ?string $exceptionMessage, ?string $errorCategory): string
    {
        if ($errorCategory === 'timeout') {
            return 'timeout';
        }

        if ($exceptionMessage && $httpStatus === null) {
            return str_contains(strtolower($exceptionMessage), 'timed out') ? 'timeout' : 'connection_error';
        }

        if ($httpStatus === null) {
            return 'unknown';
        }

        if ($httpStatus >= 500) {
            return 'http_5xx';
        }

        if ($httpStatus === 429) {
            return 'rate_limited';
        }

        if ($httpStatus === 401 || $httpStatus === 403) {
            return 'auth_failed';
        }

        if ($httpStatus >= 400) {
            return 'http_4xx';
        }

        if (is_array($response) && (isset($response['errors']) || (($response['success'] ?? null) === 0))) {
            return 'business_error';
        }

        if (is_array($response) && isset($response['contact']['id'])) {
            return 'contact_update_confirmed';
        }

        if ($httpStatus >= 200 && $httpStatus < 300) {
            return 'api_accepted';
        }

        return 'unknown';
    }

    private function statusFromClassification(string $classification, ?int $httpStatus, ?string $exceptionMessage): string
    {
        return match ($classification) {
            'api_accepted', 'contact_update_confirmed' => ActiveCampaignActivityLog::STATUS_SUCCESSFUL,
            'timeout', 'connection_error', 'unknown' => ActiveCampaignActivityLog::STATUS_UNCERTAIN,
            default => ActiveCampaignActivityLog::STATUS_FAILED,
        };
    }

    private function errorCategory(?int $httpStatus, ?string $exceptionMessage, string $classification): ?string
    {
        if (in_array($classification, ['api_accepted', 'contact_update_confirmed'], true)) {
            return null;
        }

        return $classification;
    }

    private function errorFromResponse(mixed $response, ?int $httpStatus): ?string
    {
        if ($httpStatus !== null && $httpStatus < 400) {
            if (is_array($response) && isset($response['errors'])) {
                return 'business_error';
            }

            return null;
        }

        if (is_array($response)) {
            return isset($response['message']) ? (string) $response['message'] : 'http_error';
        }

        return is_string($response) ? $response : 'http_error';
    }

    private function inferOperation(string $method, string $endpoint): string
    {
        $path = strtolower($endpoint);

        return match (true) {
            str_contains($path, 'contact/sync') => 'contact_sync',
            str_contains($path, 'contactlists') => 'list_add',
            str_contains($path, 'contacttags') && strtoupper($method) === 'DELETE' => 'tag_remove',
            str_contains($path, 'contacttags') && strtoupper($method) === 'GET' => 'tag_list',
            str_contains($path, 'contacttags') => 'tag_add',
            str_contains($path, 'fieldvalues') => 'custom_field_update',
            str_contains($path, 'ecomorders') => 'ecommerce_order',
            str_contains($path, 'trackcmp.net') => 'site_event',
            str_contains($path, '/contacts') => 'contact_lookup',
            default => strtolower($method).'_'.trim($path, '/'),
        };
    }

    private function inferEventFromEndpoint(string $endpoint, string $method): string
    {
        return 'http_'.$this->inferOperation($method, $endpoint);
    }

    /**
     * @param  array<string, mixed>|mixed  $payload
     */
    private function enrichContextFromHttp(mixed $payload, mixed $response): void
    {
        $resolver = app(ActiveCampaignMonitorContextResolver::class);
        $contactId = $this->contactIdFromResponse($response) ?? $this->contactIdFromPayload($payload);
        $email = $this->emailFromPayload($payload);

        $this->context->merge($resolver->mergeNonNull(
            $resolver->fromEmail($email),
            $resolver->fromAcContactId($contactId),
        ));

        if ($contactId) {
            $this->context->merge(['ac_contact_id' => $contactId]);
        }
    }

    private function emailFromPayload(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $contact = is_array($payload['contact'] ?? null) ? $payload['contact'] : [];
        $contactTag = is_array($payload['contactTag'] ?? null) ? $payload['contactTag'] : [];
        $email = $payload['email'] ?? $contact['email'] ?? $contactTag['email'] ?? null;

        return is_string($email) && str_contains($email, '@') ? $email : null;
    }

    private function contactIdFromPayload(mixed $payload): ?string
    {
        if (! is_array($payload)) {
            return null;
        }

        $contactTag = is_array($payload['contactTag'] ?? null) ? $payload['contactTag'] : [];
        $contactList = is_array($payload['contactList'] ?? null) ? $payload['contactList'] : [];
        $contact = $payload['contact'] ?? null;
        $id = $contactTag['contact']
            ?? $contactList['contact']
            ?? (is_array($contact) ? ($contact['id'] ?? null) : null)
            ?? (is_scalar($contact) ? $contact : null);

        return $id !== null && $id !== '' ? (string) $id : null;
    }

    private function contactIdFromResponse(mixed $response): ?string
    {
        if (! is_array($response)) {
            return null;
        }

        if (isset($response['contacts']) && is_array($response['contacts'])) {
            if (count($response['contacts']) !== 1) {
                return null;
            }

            $id = $response['contacts'][0]['id'] ?? null;

            return $id !== null && $id !== '' ? (string) $id : null;
        }

        $id = $response['contact']['id']
            ?? $response['contactTag']['contact']
            ?? $response['contactList']['contact']
            ?? null;

        return $id !== null && $id !== '' ? (string) $id : null;
    }
}
