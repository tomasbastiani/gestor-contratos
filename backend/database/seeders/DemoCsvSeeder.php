<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\User;
use App\Services\CsvImportService;
use App\Services\DocumentStore;
use App\Support\CompanyContext;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

/**
 * Unos 20 contratos cargados como si vinieran de un CSV (sin PDF), con fechas
 * relativas a hoy: vencimientos, ajustes y preavisos en las próximas semanas,
 * algunos vencidos y uno rescindido. Datos ficticios.
 */
class DemoCsvSeeder extends Seeder
{
    private const FIRST = ['Lucía', 'Mateo', 'Sofía', 'Tomás', 'Valentina', 'Joaquín', 'Martina', 'Benjamín', 'Camila', 'Facundo', 'Julieta', 'Nicolás', 'Florencia', 'Agustín', 'Paula', 'Santiago', 'Rocío', 'Ignacio', 'Milagros', 'Franco'];

    private const LAST = ['Ejemplar', 'Ficticio', 'Inventado', 'Simulado', 'Prueba', 'Demo', 'Supuesto', 'Imaginario', 'Modelo', 'Muestra'];

    public function run(): void
    {
        $company = Company::where('slug', 'inmobiliaria-austral')->firstOrFail();
        $owner = User::where('email', 'owner@demo.test')->firstOrFail();
        $t = Carbon::today();
        $header = array_keys(CsvImportService::COLUMNS);
        $lines = [implode(';', $header)];

        // [días hasta el fin, meses de plazo, moneda, ajuste, índice, frecuencia, preaviso, días hasta el próximo ajuste]
        $plan = [
            [12, 24, 'ARS', 'index', 'ICL', 6, 30, null],
            [25, 24, 'ARS', 'index', 'IPC', 4, 60, null],
            [45, 36, 'USD', 'none', null, null, 60, null],
            [52, 24, 'ARS', 'fixed_pct', null, 3, 30, null],
            [80, 24, 'ARS', 'index', 'ICL', 6, 90, null],
            [88, 12, 'ARS', 'index', 'CVS', 3, null, null],
            [null, 24, 'ARS', 'index', 'ICL', 6, 30, 3],
            [null, 24, 'ARS', 'index', 'IPC', 4, 30, 5],
            [null, 36, 'ARS', 'fixed_pct', null, 3, 60, 9],
            [null, 24, 'ARS', 'index', 'casa_propia', 6, 30, 14],
            [null, 24, 'ARS', 'index', 'ICL', 4, 30, 21],
            [null, 36, 'USD', 'none', null, null, 90, null],
            [null, 24, 'ARS', 'index', 'UVA', 6, 30, 27],
            [200, 24, 'ARS', 'index', 'IPC', 3, 30, null],
            [400, 36, 'ARS', 'index', 'ICL', 6, 60, null],
            [-5, 24, 'ARS', 'index', 'ICL', 6, 30, null],
            [-20, 24, 'ARS', 'none', null, null, null, null],
            [-60, 12, 'ARS', 'index', 'IPC', 4, 30, null],
            [150, 24, 'ARS', 'index', 'ICL', 6, 30, null], // se rescinde
            [320, 24, 'USD', 'none', null, null, 60, null],
        ];

        foreach ($plan as $i => [$endIn, $months, $cur, $adj, $index, $freq, $notice, $adjIn]) {
            if ($adjIn !== null) {
                // El próximo ajuste cae en $adjIn días: inicio = (hoy + días) − k × frecuencia.
                $start = $t->copy()->addDays($adjIn)->subMonthsNoOverflow($freq * 2);
                $end = $start->copy()->addMonthsNoOverflow($months)->subDay();
            } else {
                $end = $t->copy()->addDays($endIn);
                $start = $end->copy()->addDay()->subMonthsNoOverflow($months);
            }
            $type = $i % 7 === 3 ? 'comercial' : ($i % 9 === 5 ? 'cochera' : 'vivienda');
            $amount = $cur === 'USD' ? (string) (900 + 150 * $i) : (string) (380000 + 15000 * $i);
            $row = [
                'tipo_contrato' => $type,
                'direccion' => 'Calle Inventada '.(1000 + 37 * $i),
                'unidad' => $type === 'cochera' ? 'cochera '.($i + 1) : ($i % 2 ? ($i % 5 + 1).'° '.chr(65 + $i % 4) : ''),
                'ciudad' => $i % 3 ? 'Villa Ficción' : 'Pueblo Ejemplo',
                'provincia' => 'Provincia Ejemplo',
                'locador_nombre' => self::FIRST[($i + 7) % 20].' '.self::LAST[($i + 3) % 10],
                'locador_tipo_doc' => 'DNI',
                'locador_doc' => (string) (17000000 + $i * 312457),
                'locatario_nombre' => self::FIRST[$i].' '.self::LAST[$i % 10],
                'locatario_tipo_doc' => 'DNI',
                'locatario_doc' => (string) (30000000 + $i * 271829),
                'garante_nombre' => '', 'garante_tipo_doc' => '', 'garante_doc' => '',
                'fecha_firma' => $start->copy()->subDays(7)->format('d/m/Y'),
                'fecha_inicio' => $start->format('d/m/Y'),
                'fecha_fin' => $end->format('d/m/Y'),
                'plazo_meses' => (string) $months,
                'monto' => $amount,
                'moneda' => $cur,
                'dia_pago' => '10',
                'tipo_ajuste' => $adj,
                'indice' => $index ?? '',
                'frecuencia_ajuste_meses' => $freq ? (string) $freq : '',
                'porcentaje_ajuste' => $adj === 'fixed_pct' ? '7,5' : '',
                'deposito' => $amount,
                'preaviso_dias' => $notice ? (string) $notice : '',
                'tipo_garantia' => $i % 4 === 0 ? 'seguro_caucion' : 'propietaria',
                'poliza_numero' => $i % 4 === 0 ? 'CAU-DEMO-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT) : '',
                'poliza_vencimiento' => $i % 4 === 0 ? $t->copy()->addDays(10 + 9 * $i)->format('d/m/Y') : '',
                'responsable_email' => $i % 2 ? 'operador@demo.test' : 'owner@demo.test',
                'activar' => 'si',
            ];
            $lines[] = implode(';', array_map(fn ($c) => $row[$c], $header));
        }

        CompanyContext::run($company->id, function () use ($company, $owner, $lines, $t) {
            $service = app(CsvImportService::class);
            $path = 'csv_imports/'.$company->id.'/demo-cartera.csv';
            DocumentStore::disk()->put($path, implode("\r\n", $lines)."\r\n");
            $import = $service->previewFromPath($owner, $path, 'cartera-demo.csv');
            $import = $service->apply($import, $owner);
            $ids = $import->created_ids['contracts'] ?? [];

            // Eventos de antes de hoy: se dan por hechos, salvo los de los contratos vencidos.
            ContractEvent::whereIn('contract_id', $ids)->where('status', 'pending')
                ->whereDate('due_date', '<', $t->copy()->subDays(3)->toDateString())
                ->whereHas('contract', fn ($q) => $q->where('status', '!=', 'expired'))
                ->update(['status' => 'done', 'done_at' => now(), 'notes' => 'Anterior a la carga en el sistema (datos de demo)']);

            // Uno rescindido.
            $terminated = Contract::whereIn('id', $ids)->where('rent_amount', '650000.00')->first()
                ?? Contract::whereIn('id', $ids)->whereIn('status', Contract::LIVE_STATUSES)->latest('id')->first();
            if ($terminated) {
                $terminated->update(['terminated_at' => $t->copy()->subDays(10)->toDateString(), 'termination_reason' => 'Rescisión anticipada acordada por las partes (demo)']);
                $terminated->setStatus('terminated', $owner->id, 'Rescisión registrada');
                $terminated->events()->where('status', 'pending')->where('type', '!=', 'deposit_return')->update(['status' => 'dismissed', 'notes' => 'Contrato rescindido']);
            }
        });
    }
}
