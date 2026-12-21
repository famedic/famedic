<?php

namespace App\Listeners\ActiveCampaign;

use App\Models\ActiveCampaignDispatch;
use App\Services\ActiveCampaign\Monitor\ActiveCampaignActivityRecorder;
use App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorContext;
use App\Support\ActiveCampaign\ActiveCampaignEventCatalog;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;

class BindActiveCampaignMonitorContext
{
    public function __construct(
        private ActiveCampaignMonitorContext $context,
        private ActiveCampaignActivityRecorder $recorder,
    ) {
    }

    public function handleProcessing(JobProcessing $event): void
    {
        $jobClass = $event->job->resolveName();
        if (! ActiveCampaignEventCatalog::isActiveCampaignJob($jobClass)) {
            return;
        }

        $payload = $event->job->payload();
        $command = $this->unserializeCommand($payload['data']['command'] ?? null);
        $dispatchId = is_object($command) && isset($command->dispatchId) ? (int) $command->dispatchId : null;
        $dispatch = $dispatchId ? ActiveCampaignDispatch::query()->find($dispatchId) : null;
        $attempt = method_exists($event->job, 'attempts') ? (int) $event->job->attempts() : 1;
        $uuid = method_exists($event->job, 'uuid') ? $event->job->uuid() : null;

        $businessEvent = $dispatch?->event_type ?: ActiveCampaignEventCatalog::businessEventForJob($jobClass);

        $this->context->push([
            'correlation_id' => $uuid ?: ($dispatch?->idempotency_key ?: null),
            'business_event' => $businessEvent,
            'trigger_name' => $jobClass,
            'origin' => 'queue_job',
            'entity_type' => $dispatch?->entity_type,
            'entity_id' => $dispatch?->entity_id,
            'user_id' => $dispatch?->user_id,
            'customer_id' => $dispatch?->customer_id,
            'purchase_id' => $dispatch?->related_entity_type === 'laboratory_purchase' ? $dispatch->related_entity_id : null,
            'cart_id' => $dispatch?->entity_type === 'cart' ? $dispatch->entity_id : null,
            'dispatch_id' => $dispatch?->id,
            'job_class' => $jobClass,
            'job_uuid' => $uuid,
            'attempt' => $attempt,
        ]);

        $this->recorder->startEvent([
            'status' => $attempt > 1 ? 'retrying' : 'processing',
            'attempt' => $attempt,
        ]);
    }

    public function handleProcessed(JobProcessed $event): void
    {
        $jobClass = $event->job->resolveName();
        if (! ActiveCampaignEventCatalog::isActiveCampaignJob($jobClass)) {
            return;
        }

        $this->recorder->finishEvent();
        $this->context->pop();
    }

    public function handleFailed(JobFailed $event): void
    {
        $jobClass = $event->job->resolveName();
        if (! ActiveCampaignEventCatalog::isActiveCampaignJob($jobClass)) {
            return;
        }

        $attempts = method_exists($event->job, 'attempts') ? (int) $event->job->attempts() : 1;
        $maxTries = $event->job->maxTries() ?? 1;
        $status = $attempts < $maxTries ? 'retrying' : 'failed';

        $this->recorder->finishEvent($status);
        $this->context->pop();
    }

    private function unserializeCommand(mixed $command): mixed
    {
        if (! is_string($command)) {
            return null;
        }

        try {
            return unserialize($command);
        } catch (\Throwable) {
            return null;
        }
    }
}
