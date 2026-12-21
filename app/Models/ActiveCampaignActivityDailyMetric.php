<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ActiveCampaignActivityDailyMetric extends Model
{
    protected $table = 'active_campaign_activity_daily_metrics';

    protected $fillable = [
        'metric_date',
        'environment',
        'business_events',
        'http_requests',
        'successful_requests',
        'failed_requests',
        'skipped_operations',
        'pending_operations',
        'retries',
        'unique_contacts',
        'avg_duration_ms',
        'p95_duration_ms',
    ];

    protected function casts(): array
    {
        return [
            'metric_date' => 'date',
        ];
    }
}
