<?php

namespace App\Console\Commands;

use App\Services\AlertDispatcher;
use Carbon\Carbon;
use Illuminate\Console\Command;

class DailyAlerts extends Command
{
    protected $signature = 'contracts:daily-alerts {--date= : Simular otra fecha (AAAA-MM-DD)}';

    protected $description = 'Envía los avisos del día y actualiza los estados de los contratos';

    public function handle(AlertDispatcher $dispatcher): int
    {
        $today = $this->option('date') ? Carbon::parse($this->option('date')) : null;
        $r = $dispatcher->run($today);
        $this->info("Avisos enviados: {$r['sent']}. Contratos con estado actualizado: {$r['contracts_updated']}.");

        return self::SUCCESS;
    }
}
