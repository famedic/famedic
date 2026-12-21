<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Monitor ActiveCampaign
    |--------------------------------------------------------------------------
    | Observabilidad de envíos. No altera el comportamiento de la integración.
    | Si la bitácora falla, el envío original debe continuar.
    */
    'enabled' => filter_var(env('ACTIVE_CAMPAIGN_MONITOR_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
    'log_reads_without_context' => filter_var(env('ACTIVE_CAMPAIGN_MONITOR_LOG_READS', false), FILTER_VALIDATE_BOOLEAN),
    'timezone' => env('ACTIVE_CAMPAIGN_MONITOR_TIMEZONE', 'America/Mexico_City'),
    'payload_max_bytes' => (int) env('ACTIVE_CAMPAIGN_MONITOR_PAYLOAD_MAX_BYTES', 8192),
    'response_max_bytes' => (int) env('ACTIVE_CAMPAIGN_MONITOR_RESPONSE_MAX_BYTES', 8192),
    'error_max_chars' => (int) env('ACTIVE_CAMPAIGN_MONITOR_ERROR_MAX_CHARS', 500),
    'export_max_rows' => (int) env('ACTIVE_CAMPAIGN_MONITOR_EXPORT_MAX_ROWS', 5000),
    'retention_detail_days' => (int) env('ACTIVE_CAMPAIGN_MONITOR_RETENTION_DAYS', 90),
    'retention_metrics_days' => (int) env('ACTIVE_CAMPAIGN_MONITOR_METRICS_RETENTION_DAYS', 365),
    'prune_batch_size' => (int) env('ACTIVE_CAMPAIGN_MONITOR_PRUNE_BATCH', 500),
    'capture_started_at' => env('ACTIVE_CAMPAIGN_MONITOR_CAPTURE_STARTED_AT'),
];
