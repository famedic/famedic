<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('active_campaign_activity_events')) {
            Schema::create('active_campaign_activity_events', function (Blueprint $table) {
                $table->id();
                $table->string('correlation_id', 80);
                $table->unique('correlation_id', 'ac_evt_correlation_uq');
                $table->string('business_event', 80);
                $table->string('trigger_name', 120)->nullable();
                $table->string('origin', 80)->nullable();
                $table->string('entity_type', 64)->nullable();
                $table->unsignedBigInteger('entity_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('purchase_id')->nullable();
                $table->unsignedBigInteger('cart_id')->nullable();
                $table->unsignedBigInteger('dispatch_id')->nullable();
                $table->string('job_class', 191)->nullable();
                $table->string('job_uuid', 64)->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->string('status', 32)->default('pending');
                $table->string('environment', 32)->nullable();
                $table->string('skip_reason', 120)->nullable();
                $table->timestamp('started_at')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();

                $table->index('started_at', 'ac_evt_started_idx');
                $table->index('status', 'ac_evt_status_idx');
                $table->index('business_event', 'ac_evt_event_idx');
                $table->index(['entity_type', 'entity_id'], 'ac_evt_entity_idx');
                $table->index('customer_id', 'ac_evt_customer_idx');
                $table->index('user_id', 'ac_evt_user_idx');
                $table->index('purchase_id', 'ac_evt_purchase_idx');
                $table->index('cart_id', 'ac_evt_cart_idx');
                $table->index('dispatch_id', 'ac_evt_dispatch_idx');
                $table->index('job_uuid', 'ac_evt_job_idx');
                $table->index(['business_event', 'started_at'], 'ac_evt_event_started_idx');
                $table->index(['status', 'started_at'], 'ac_evt_status_started_idx');
            });
        }

        if (! Schema::hasTable('active_campaign_activity_logs')) {
            Schema::create('active_campaign_activity_logs', function (Blueprint $table) {
                $table->id();
                $table->string('correlation_id', 80);
                $table->index('correlation_id', 'ac_log_correlation_idx');
                $table->foreignId('event_id')->nullable()->constrained('active_campaign_activity_events')->nullOnDelete();
                $table->string('record_kind', 24)->default('http_request');
                $table->string('business_event', 80)->nullable();
                $table->string('operation_type', 80)->nullable();
                $table->string('origin', 80)->nullable();
                $table->string('entity_type', 64)->nullable();
                $table->unsignedBigInteger('entity_id')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
                $table->unsignedBigInteger('purchase_id')->nullable();
                $table->unsignedBigInteger('cart_id')->nullable();
                $table->unsignedBigInteger('dispatch_id')->nullable();
                $table->string('job_class', 191)->nullable();
                $table->string('job_uuid', 64)->nullable();
                $table->unsignedSmallInteger('attempt')->default(1);
                $table->string('environment', 32)->nullable();
                $table->string('http_method', 12)->nullable();
                $table->string('endpoint', 255)->nullable();
                $table->string('ac_contact_id', 32)->nullable();
                $table->json('tags')->nullable();
                $table->json('lists')->nullable();
                $table->json('custom_fields')->nullable();
                $table->json('fields_sent')->nullable();
                $table->json('request_payload')->nullable();
                $table->unsignedSmallInteger('http_status')->nullable();
                $table->string('status', 32)->default('processing');
                $table->string('result_classification', 48)->nullable();
                $table->json('response_payload')->nullable();
                $table->unsignedInteger('duration_ms')->nullable();
                $table->string('error_category', 48)->nullable();
                $table->string('error_message', 500)->nullable();
                $table->string('skip_reason', 120)->nullable();
                $table->string('idempotency_key', 191)->nullable();
                $table->timestamp('requested_at')->nullable();
                $table->timestamp('responded_at')->nullable();
                $table->timestamps();

                $table->index('requested_at', 'ac_log_requested_idx');
                $table->index('status', 'ac_log_status_idx');
                $table->index('business_event', 'ac_log_event_idx');
                $table->index('operation_type', 'ac_log_operation_idx');
                $table->index(['entity_type', 'entity_id'], 'ac_log_entity_idx');
                $table->index('customer_id', 'ac_log_customer_idx');
                $table->index('user_id', 'ac_log_user_idx');
                $table->index('purchase_id', 'ac_log_purchase_idx');
                $table->index('cart_id', 'ac_log_cart_idx');
                $table->index('dispatch_id', 'ac_log_dispatch_idx');
                $table->index('ac_contact_id', 'ac_log_contact_idx');
                $table->index('http_status', 'ac_log_http_idx');
                $table->index('job_uuid', 'ac_log_job_idx');
                $table->index('record_kind', 'ac_log_kind_idx');
                $table->index(['status', 'requested_at'], 'ac_log_status_req_idx');
                $table->index(['business_event', 'requested_at'], 'ac_log_event_req_idx');
                $table->index(['operation_type', 'requested_at'], 'ac_log_op_req_idx');
                $table->unique('idempotency_key', 'ac_log_idempotency_uq');
            });
        }

        if (! Schema::hasTable('active_campaign_activity_daily_metrics')) {
            Schema::create('active_campaign_activity_daily_metrics', function (Blueprint $table) {
                $table->id();
                $table->date('metric_date');
                $table->string('environment', 32)->nullable();
                $table->unsignedInteger('business_events')->default(0);
                $table->unsignedInteger('http_requests')->default(0);
                $table->unsignedInteger('successful_requests')->default(0);
                $table->unsignedInteger('failed_requests')->default(0);
                $table->unsignedInteger('skipped_operations')->default(0);
                $table->unsignedInteger('pending_operations')->default(0);
                $table->unsignedInteger('retries')->default(0);
                $table->unsignedInteger('unique_contacts')->default(0);
                $table->unsignedInteger('avg_duration_ms')->nullable();
                $table->unsignedInteger('p95_duration_ms')->nullable();
                $table->timestamps();

                $table->unique(['metric_date', 'environment'], 'ac_metric_date_env_uq');
                $table->index('metric_date', 'ac_metric_date_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('active_campaign_activity_logs');
        Schema::dropIfExists('active_campaign_activity_events');
        Schema::dropIfExists('active_campaign_activity_daily_metrics');
    }
};
