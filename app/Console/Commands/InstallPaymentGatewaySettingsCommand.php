<?php

namespace App\Console\Commands;

use Database\Seeders\PaymentGatewaySettingsSeeder;
use Illuminate\Console\Command;

class InstallPaymentGatewaySettingsCommand extends Command
{
    protected $signature = 'payment-gateways:install';

    protected $description = 'Crea el permiso y la configuración inicial de pasarelas de pago. Seguro para Forge; no desactiva pasarelas existentes.';

    public function handle(PaymentGatewaySettingsSeeder $seeder): int
    {
        $seeder->setCommand($this);
        $seeder->run();

        $this->info('Configuración de pasarelas instalada. EfevooPay permanece activa si aún no existía.');

        return self::SUCCESS;
    }
}
