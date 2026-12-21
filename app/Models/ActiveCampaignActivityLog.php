<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ActiveCampaignActivityLog extends Model
{
    public const KIND_HTTP = 'http_request';

    public const KIND_SKIPPED = 'skipped';

    public const KIND_PENDING = 'pending';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCESSFUL = 'successful';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_RETRYING = 'retrying';

    public const STATUS_UNCERTAIN = 'uncertain';

    protected $table = 'active_campaign_activity_logs';

    protected $fillable = [
        'correlation_id',
        'event_id',
        'record_kind',
        'business_event',
        'operation_type',
        'origin',
        'entity_type',
        'entity_id',
        'user_id',
        'customer_id',
        'purchase_id',
        'cart_id',
        'dispatch_id',
        'job_class',
        'job_uuid',
        'attempt',
        'environment',
        'http_method',
        'endpoint',
        'ac_contact_id',
        'tags',
        'lists',
        'custom_fields',
        'fields_sent',
        'request_payload',
        'http_status',
        'status',
        'result_classification',
        'response_payload',
        'duration_ms',
        'error_category',
        'error_message',
        'skip_reason',
        'idempotency_key',
        'requested_at',
        'responded_at',
    ];

    protected function casts(): array
    {
        return [
            'tags' => 'array',
            'lists' => 'array',
            'custom_fields' => 'array',
            'fields_sent' => 'array',
            'request_payload' => 'array',
            'response_payload' => 'array',
            'requested_at' => 'datetime',
            'responded_at' => 'datetime',
        ];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(ActiveCampaignActivityEvent::class, 'event_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
