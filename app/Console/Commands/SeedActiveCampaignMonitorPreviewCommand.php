<?php

namespace App\Console\Commands;

use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

class SeedActiveCampaignMonitorPreviewCommand extends Command
{
    protected $signature = 'activecampaign:seed-monitor-preview
                            {--force : Confirma que se usa una base de preview aislada}
                            {--with-admin : Crea un administrador de demostración}';

    protected $description = 'Carga datos sintéticos del Monitor ActiveCampaign. Solo en bases *ac_monitor_preview*.';

    public function handle(): int
    {
        $database = (string) config('database.connections.'.config('database.default').'.database');

        if (! str_contains($database, 'ac_monitor_preview')) {
            $this->error("Abortado: la base actual ({$database}) no es una preview aislada.");

            return self::FAILURE;
        }

        if (! $this->option('force')) {
            $this->error('Abortado: se requiere --force.');

            return self::FAILURE;
        }

        if (! Schema::hasTable('active_campaign_activity_logs')) {
            $this->error('Las tablas del monitor no existen. Ejecuta las migraciones contra la base aislada.');

            return self::FAILURE;
        }

        if ($this->option('with-admin')) {
            $this->seedAdmin();
        }

        $this->seedSyntheticLogs();
        $this->info('Datos sintéticos listos. Origen: synthetic_preview. No son envíos reales a ActiveCampaign.');

        return self::SUCCESS;
    }

    private function seedAdmin(): void
    {
        Permission::findOrCreate('activecampaign.manage', 'web');

        $user = User::query()->where('email', 'ac-monitor-preview@famedic.test')->first();

        if (! $user) {
            $user = User::factory()->withAdministrator()->withVerifiedEmail()->create([
                'email' => 'ac-monitor-preview@famedic.test',
                'name' => 'Monitor',
                'paternal_lastname' => 'Preview',
                'maternal_lastname' => 'Sintetico',
                'password' => Hash::make('password'),
            ]);
        } elseif (! $user->administrator) {
            $user->administrator()->create();
            $user->load('administrator');
        }

        $user->administrator->givePermissionTo('activecampaign.manage');
        $this->info('Admin preview: ac-monitor-preview@famedic.test / password');
    }

    private function seedSyntheticLogs(): void
    {
        ActiveCampaignActivityLog::query()->where('origin', 'synthetic_preview')->delete();
        ActiveCampaignActivityEvent::query()->where('origin', 'synthetic_preview')->delete();

        $now = now();

        $registration = $this->event('corr-preview-register-1', 'user_registered', 'RegisteredUserController::store', 'successful', $now->copy()->subHours(2), [
            'entity_type' => 'user',
            'entity_id' => 900001,
            'user_id' => 900001,
            'customer_id' => 900001,
            'attempts' => 1,
        ]);
        $this->http($registration, [
            'operation_type' => 'contact_sync',
            'http_method' => 'POST',
            'endpoint' => '/api/3/contact/sync',
            'status' => 'successful',
            'http_status' => 200,
            'duration_ms' => 180,
            'ac_contact_id' => '90001',
            'fields_sent' => ['email', 'firstName', 'phone', 'fieldValues'],
            'custom_fields' => ['18', '19', '2', '3', '6', '8', '10'],
            'lists' => ['5'],
            'tags' => [],
            'result_classification' => 'contact_update_confirmed',
            'request_payload' => ['contact' => ['email' => 'p***@famedic.test', 'firstName' => 'M***']],
            'response_payload' => ['contact' => ['id' => '90001']],
            'requested_at' => $now->copy()->subHours(2),
        ]);
        $this->http($registration, [
            'operation_type' => 'contact_tag',
            'http_method' => 'POST',
            'endpoint' => '/api/3/contactTags',
            'status' => 'successful',
            'http_status' => 201,
            'duration_ms' => 95,
            'ac_contact_id' => '90001',
            'tags' => ['3'],
            'result_classification' => 'api_accepted',
            'request_payload' => ['contactTag' => ['contact' => '90001', 'tag' => '3']],
            'response_payload' => ['contactTag' => ['id' => '1']],
            'requested_at' => $now->copy()->subHours(2)->addSeconds(1),
        ]);

        $lab = $this->event('corr-preview-lab-1', 'laboratory_purchase_completed', 'ActiveCampaignOrderDriver', 'successful', $now->copy()->subHour(), [
            'entity_type' => 'laboratory_purchase',
            'entity_id' => 900010,
            'purchase_id' => 900010,
            'customer_id' => 900002,
            'job_class' => 'App\\Jobs\\ActiveCampaign\\DispatchActiveCampaignOutboundJob',
        ]);
        $this->http($lab, [
            'operation_type' => 'ecom_order',
            'http_method' => 'POST',
            'endpoint' => '/api/3/ecomOrders',
            'status' => 'successful',
            'http_status' => 201,
            'duration_ms' => 240,
            'tags' => ['18', 'Compra-lab-sin-cita'],
            'fields_sent' => ['orderNumber', 'totalPrice', 'connectionid'],
            'result_classification' => 'api_accepted',
            'request_payload' => ['ecomOrder' => ['orderNumber' => 'FM-PREVIEW-900010', 'totalPrice' => '[redacted]']],
            'response_payload' => ['ecomOrder' => ['id' => '77']],
            'requested_at' => $now->copy()->subHour(),
        ]);

        $skippedCart = $this->event('corr-preview-skip-cart', 'cart_item_added', 'SendCartAddedToActiveCampaignJob', 'skipped', $now->copy()->subMinutes(40), [
            'entity_type' => 'laboratory_cart_item',
            'entity_id' => 900020,
            'customer_id' => 900003,
            'cart_id' => 900020,
            'skip_reason' => 'non_production_environment',
            'job_class' => 'App\\Jobs\\SendCartAddedToActiveCampaignJob',
        ]);
        $this->skip($skippedCart, 'non_production_environment', $now->copy()->subMinutes(40));

        $abandoned = $this->event('corr-preview-abandoned', 'cart_abandoned_legacy', 'SendCartAbandonedToActiveCampaignJob', 'skipped', $now->copy()->subMinutes(25), [
            'entity_type' => 'laboratory_cart',
            'entity_id' => 900021,
            'cart_id' => 900021,
            'customer_id' => 900003,
            'skip_reason' => 'tag_abandoned_carts_disabled',
            'job_class' => 'App\\Jobs\\SendCartAbandonedToActiveCampaignJob',
        ]);
        $this->skip($abandoned, 'tag_abandoned_carts_disabled', $now->copy()->subMinutes(25));

        $failed = $this->event('corr-preview-pay-fail', 'payment_declined', 'ActiveCampaignPaymentDriver::handleDeclined', 'failed', $now->copy()->subMinutes(18), [
            'entity_type' => 'payment',
            'entity_id' => 900030,
            'customer_id' => 900004,
        ]);
        $this->http($failed, [
            'operation_type' => 'contact_tag',
            'http_method' => 'POST',
            'endpoint' => '/api/3/contactTags',
            'status' => 'failed',
            'http_status' => 404,
            'duration_ms' => 110,
            'error_category' => 'not_found',
            'error_message' => 'Tag WA-PagoRechazado no encontrado (sintético)',
            'tags' => ['WA-PagoRechazado'],
            'result_classification' => 'rejected',
            'request_payload' => ['contactTag' => ['tag' => 'WA-PagoRechazado']],
            'response_payload' => ['message' => 'Tag not found'],
            'requested_at' => $now->copy()->subMinutes(18),
        ]);

        $retry = $this->event('corr-preview-retry', 'membership_activated', 'SendMembershipActivatedToActiveCampaignJob', 'successful', $now->copy()->subMinutes(12), [
            'entity_type' => 'medical_attention_subscription',
            'entity_id' => 900040,
            'customer_id' => 900005,
            'attempts' => 2,
            'job_class' => 'App\\Jobs\\SendMembershipActivatedToActiveCampaignJob',
        ]);
        $this->http($retry, [
            'operation_type' => 'contact_lookup',
            'http_method' => 'GET',
            'endpoint' => '/api/3/contacts',
            'status' => 'failed',
            'http_status' => 429,
            'duration_ms' => 60,
            'attempt' => 1,
            'error_category' => 'rate_limit',
            'error_message' => 'Too Many Requests (sintético)',
            'result_classification' => 'rejected',
            'requested_at' => $now->copy()->subMinutes(12),
        ]);
        $this->http($retry, [
            'operation_type' => 'contact_tag',
            'http_method' => 'POST',
            'endpoint' => '/api/3/contactTags',
            'status' => 'successful',
            'http_status' => 201,
            'duration_ms' => 88,
            'attempt' => 2,
            'tags' => ['21'],
            'ac_contact_id' => '90005',
            'result_classification' => 'api_accepted',
            'requested_at' => $now->copy()->subMinutes(11),
        ]);

        $timeout = $this->event('corr-preview-timeout', 'invoice_available', 'InvoiceObserver::created', 'uncertain', $now->copy()->subMinutes(8), [
            'entity_type' => 'invoice',
            'entity_id' => 900050,
            'customer_id' => 900006,
        ]);
        $this->http($timeout, [
            'operation_type' => 'contact_tag',
            'http_method' => 'POST',
            'endpoint' => '/api/3/contactTags',
            'status' => 'uncertain',
            'http_status' => null,
            'duration_ms' => 30000,
            'error_category' => 'timeout',
            'error_message' => 'cURL error 28: timeout (sintético)',
            'tags' => ['25'],
            'result_classification' => 'unknown',
            'requested_at' => $now->copy()->subMinutes(8),
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function event(string $correlationId, string $businessEvent, string $trigger, string $status, $startedAt, array $attributes = []): ActiveCampaignActivityEvent
    {
        return ActiveCampaignActivityEvent::query()->create(array_merge([
            'correlation_id' => $correlationId,
            'business_event' => $businessEvent,
            'trigger_name' => $trigger,
            'origin' => 'synthetic_preview',
            'status' => $status,
            'environment' => 'local',
            'attempts' => 1,
            'started_at' => $startedAt,
            'finished_at' => $startedAt,
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function http(ActiveCampaignActivityEvent $event, array $attributes): void
    {
        $requestedAt = $attributes['requested_at'] ?? $event->started_at;

        ActiveCampaignActivityLog::query()->create(array_merge([
            'correlation_id' => $event->correlation_id,
            'event_id' => $event->id,
            'record_kind' => ActiveCampaignActivityLog::KIND_HTTP,
            'business_event' => $event->business_event,
            'origin' => 'synthetic_preview',
            'entity_type' => $event->entity_type,
            'entity_id' => $event->entity_id,
            'user_id' => $event->user_id,
            'customer_id' => $event->customer_id,
            'purchase_id' => $event->purchase_id,
            'cart_id' => $event->cart_id,
            'job_class' => $event->job_class,
            'attempt' => 1,
            'environment' => 'local',
            'requested_at' => $requestedAt,
            'responded_at' => $requestedAt,
            'idempotency_key' => $event->correlation_id.'-'.($attributes['operation_type'] ?? 'http').'-'.($attributes['attempt'] ?? 1),
        ], $attributes));
    }

    private function skip(ActiveCampaignActivityEvent $event, string $reason, $at): void
    {
        ActiveCampaignActivityLog::query()->create([
            'correlation_id' => $event->correlation_id,
            'event_id' => $event->id,
            'record_kind' => ActiveCampaignActivityLog::KIND_SKIPPED,
            'business_event' => $event->business_event,
            'operation_type' => 'skipped',
            'origin' => 'synthetic_preview',
            'entity_type' => $event->entity_type,
            'entity_id' => $event->entity_id,
            'customer_id' => $event->customer_id,
            'cart_id' => $event->cart_id,
            'job_class' => $event->job_class,
            'attempt' => 1,
            'environment' => 'local',
            'status' => ActiveCampaignActivityLog::STATUS_SKIPPED,
            'skip_reason' => $reason,
            'result_classification' => 'skipped_by_config',
            'requested_at' => $at,
            'idempotency_key' => $event->correlation_id.'-skip',
        ]);
    }
}
