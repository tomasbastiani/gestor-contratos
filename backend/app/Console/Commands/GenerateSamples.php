<?php

namespace App\Console\Commands;

use App\Support\SampleContracts;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Genera los PDFs de ejemplo y sus fixtures JSON (valores esperados del driver fake).
 */
class GenerateSamples extends Command
{
    protected $signature = 'contracts:samples {--date= : Fecha de referencia (AAAA-MM-DD), por defecto hoy} {--out= : Carpeta de salida}';

    protected $description = 'Genera los contratos de ejemplo en PDF y sus fixtures JSON';

    public function handle(): int
    {
        $today = $this->option('date') ? Carbon::parse($this->option('date')) : Carbon::today();
        $out = $this->option('out') ?: storage_path('app/samples');
        if (! is_dir($out)) {
            mkdir($out, 0775, true);
        }
        foreach (SampleContracts::definitions($today) as $key => $d) {
            file_put_contents("$out/$key.pdf", SampleContracts::pdf($d));
            file_put_contents("$out/$key.json", json_encode(SampleContracts::fixture($d), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            if (isset($d['addendum'])) {
                file_put_contents("$out/$key-adenda.pdf", SampleContracts::addendumPdf($d));
                file_put_contents("$out/$key-adenda.json", json_encode(SampleContracts::addendumFixture($d), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            }
            $this->line("Generado: $key");
        }
        file_put_contents("$out/escaneado.pdf", SampleContracts::scannedPdf());
        $this->info("Listo en $out (fecha de referencia {$today->toDateString()}).");

        return self::SUCCESS;
    }
}
