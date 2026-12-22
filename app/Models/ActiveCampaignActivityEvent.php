<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ActiveCampaignActivityEvent extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_SUCCESSFUL = 'successful';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_RETRYING = 'retrying';

    public const STATUS_UNCERTAIN = 'uncertain';

    protected $table = 'active_campaign_activity_events';

    protected $fillable = [
        'correlation_id',
        'business_event',
        'trigger_name',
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
        'attempts',
        'status',
        'environment',
        'skip_reason',
        'started_at',
        'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(ActiveCampaignActivityLog::class, 'event_id');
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
