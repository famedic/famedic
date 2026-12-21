<?php

namespace App\Console\Commands;

use App\Models\ActiveCampaignActivityDailyMetric;
use App\Models\ActiveCampaignActivityEvent;
use App\Models\ActiveCampaignActivityLog;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PruneActiveCampaignActivityLogsCommand extends Command
{
    protected $signature = 'activecampaign:prune-activity-logs
                            {--dry-run : Simula la limpieza sin borrar}
                            {--force : Ejecuta el borrado real}';

    protected $description = 'Limpia la bitácora ActiveCampaign por retención. Por defecto solo simula.';

    public function handle(): int
    {
        if (! Schema::hasTable('active_campaign_activity_logs')) {
            $this->warn('Las tablas del monitor no existen.');

            return self::SUCCESS;
        }

        $dryRun = ! $this->option('force') || $this->option('dry-run');
        $detailDays = (int) config('activecampaign_monitor.retention_detail_days', 90);
        $metricsDays = (int) config('activecampaign_monitor.retention_metrics_days', 365);
        $batch = (int) config('activecampaign_monitor.prune_batch_size', 500);
        $detailCutoff = now()->subDays($detailDays);
        $metricsCutoff = now()->subDays($metricsDays)->toDateString();

        $this->rollupMetrics($detailCutoff, $dryRun);

        $logCount = ActiveCampaignActivityLog::query()->where('requested_at', '<', $detailCutoff)->count();
        $eventCount = ActiveCampaignActivityEvent::query()->where('started_at', '<', $detailCutoff)->count();
        $metricCount = Schema::hasTable('active_campaign_activity_daily_metrics')
            ? ActiveCampaignActivityDailyMetric::query()->where('metric_date', '<', $metricsCutoff)->count()
            : 0;

        $this->info(($dryRun ? '[dry-run] ' : '')."Logs a depurar: {$logCount}; eventos: {$eventCount}; métricas antiguas: {$metricCount}");

        Log::info('AC Monitor: prune', [
            'dry_run' => $dryRun,
            'logs' => $logCount,
            'events' => $eventCount,
            'metrics' => $metricCount,
        ]);

        if ($dryRun) {
            $this->comment('No se borró nada. Use --force para ejecutar.');

            return self::SUCCESS;
        }

        do {
            $ids = ActiveCampaignActivityLog::query()
                ->where('requested_at', '<', $detailCutoff)
                ->orderBy('id')
                ->limit($batch)
                ->pluck('id');
            ActiveCampaignActivityLog::query()->whereIn('id', $ids)->delete();
        } while ($ids->isNotEmpty());

        do {
            $ids = ActiveCampaignActivityEvent::query()
                ->where('started_at', '<', $detailCutoff)
                ->orderBy('id')
                ->limit($batch)
                ->pluck('id');
            ActiveCampaignActivityEvent::query()->whereIn('id', $ids)->delete();
        } while ($ids->isNotEmpty());

        if (Schema::hasTable('active_campaign_activity_daily_metrics')) {
            ActiveCampaignActivityDailyMetric::query()->where('metric_date', '<', $metricsCutoff)->delete();
        }

        return self::SUCCESS;
    }

    private function rollupMetrics(Carbon $detailCutoff, bool $dryRun): void
    {
        if (! Schema::hasTable('active_campaign_activity_daily_metrics')) {
            return;
        }

        $rows = ActiveCampaignActivityLog::query()
            ->select(
                DB::raw('DATE(requested_at) as metric_date'),
                'environment',
                DB::raw("SUM(CASE WHEN record_kind = 'http_request' THEN 1 ELSE 0 END) as http_requests"),
                DB::raw("SUM(CASE WHEN record_kind = 'http_request' AND status = 'successful' THEN 1 ELSE 0 END) as successful_requests"),
                DB::raw("SUM(CASE WHEN record_kind = 'http_request' AND status = 'failed' THEN 1 ELSE 0 END) as failed_requests"),
                DB::raw("SUM(CASE WHEN record_kind = 'skipped' THEN 1 ELSE 0 END) as skipped_operations"),
                DB::raw("SUM(CASE WHEN attempt > 1 THEN 1 ELSE 0 END) as retries"),
                DB::raw('AVG(duration_ms) as avg_duration_ms')
            )
            ->where('requested_at', '<', $detailCutoff)
            ->groupBy('metric_date', 'environment')
            ->get();

        foreach ($rows as $row) {
            if ($dryRun) {
                continue;
            }

            ActiveCampaignActivityDailyMetric::query()->updateOrCreate(
                [
                    'metric_date' => $row->metric_date,
                    'environment' => $row->environment,
                ],
                [
                    'http_requests' => (int) $row->http_requests,
                    'successful_requests' => (int) $row->successful_requests,
                    'failed_requests' => (int) $row->failed_requests,
                    'skipped_operations' => (int) $row->skipped_operations,
                    'retries' => (int) $row->retries,
                    'avg_duration_ms' => $row->avg_duration_ms !== null ? (int) round((float) $row->avg_duration_ms) : null,
                    'business_events' => ActiveCampaignActivityEvent::query()
                        ->whereDate('started_at', $row->metric_date)
                        ->where('environment', $row->environment)
                        ->count(),
                ]
            );
        }
    }
}
