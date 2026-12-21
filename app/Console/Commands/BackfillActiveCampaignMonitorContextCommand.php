<?php

namespace App\Console\Commands;

use App\Services\ActiveCampaign\Monitor\ActiveCampaignMonitorBackfillService;
use Illuminate\Console\Command;

class BackfillActiveCampaignMonitorContextCommand extends Command
{
    protected $signature = 'activecampaign:backfill-monitor-context
                            {--dry-run : Reporta asociaciones sin escribir (predeterminado si no se pasa --write)}
                            {--write : Aplica asociaciones deterministas}
                            {--limit=5000 : Máximo de registros a revisar}';

    protected $description = 'Completa user/customer/contact/cart/compra en la bitácora AC solo con asociaciones deterministas. No se ejecuta en producción.';

    public function handle(ActiveCampaignMonitorBackfillService $backfill): int
    {
        if (app()->isProduction()) {
            $this->error('Este comando no se ejecuta en producción.');

            return self::FAILURE;
        }

        $write = (bool) $this->option('write') && ! $this->option('dry-run');
        $limit = max(1, (int) $this->option('limit'));

        $this->info($write
            ? 'Aplicando asociaciones deterministas (write).'
            : 'Modo dry-run: no se modifican registros.');

        $result = $backfill->run($write, $limit);

        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Revisados', $result['scanned']],
                ['Identificables', $result['identifiable']],
                ['No identificables', $result['unidentifiable']],
                ['Actualizados', $result['updated']],
            ],
        );

        foreach (array_slice($result['associations'], 0, 50) as $row) {
            $this->line(sprintf(
                '#%d %s %s',
                $row['log_id'],
                $row['correlation_id'],
                json_encode($row['changes'], JSON_UNESCAPED_UNICODE),
            ));
        }

        if (count($result['associations']) > 50) {
            $this->comment('Se omitieron '.((int) count($result['associations']) - 50).' asociaciones adicionales en la salida.');
        }

        $this->comment('No se modifican payloads originales. Las asociaciones se limitan a IDs internos y ac_contact_id.');

        return self::SUCCESS;
    }
}
