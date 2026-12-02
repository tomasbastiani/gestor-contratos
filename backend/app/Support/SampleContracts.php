<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * Contratos de ejemplo (sección 8 de SPEC.md). Todos los datos son ficticios.
 * Las fechas son relativas a $today para que haya alertas próximas.
 */
class SampleContracts
{
    /** @return array<string, array> clave => definición */
    public static function definitions(Carbon $today): array
    {
        $som = $today->copy()->startOfMonth();

        // 1. Vivienda en pesos, IPC cada 4 meses, 24 meses, inicio hace 22 meses (vence pronto).
        $s1 = $som->copy()->subMonths(22);
        // 2. Local comercial en dólares, sin ajuste, 36 meses, póliza vence en 20 días.
        $s2 = $som->copy()->subMonths(12);
        // 3. Vivienda en pesos, 8 % trimestral, 12 meses, sin preaviso.
        $s3 = $som->copy()->subMonths(2);
        // 4. Cochera en pesos, ICL semestral, 12 meses + adenda que extiende 6 meses.
        $s4 = $som->copy()->subMonths(11);

        $defs = [
            'vivienda-ipc' => [
                'title' => 'CONTRATO DE LOCACIÓN DE VIVIENDA',
                'type' => 'vivienda',
                'type_clause' => 'destinado exclusivamente a vivienda familiar',
                'signed' => $s1->copy()->subDays(10),
                'parties' => [
                    ['role' => 'locador', 'name' => 'Ana Ficticia Ejemplar', 'doc_type' => 'DNI', 'doc' => '20.123.456', 'address' => 'Calle Inventada 100, Villa Ficción', 'label' => 'LA LOCADORA'],
                    ['role' => 'locatario', 'name' => 'Bruno Inventado Pérez', 'doc_type' => 'DNI', 'doc' => '30.111.222', 'address' => 'Pasaje Simulado 45, Villa Ficción', 'label' => 'EL LOCATARIO'],
                    ['role' => 'garante', 'name' => 'Hugo Fiador Ejemplo', 'doc_type' => 'DNI', 'doc' => '14.555.666', 'address' => 'Calle de la Garantía 55, Villa Ficción', 'label' => 'EL GARANTE'],
                ],
                'property' => ['address' => 'Avenida de los Ejemplos 742', 'unit_text' => 'piso 3° B', 'unit' => '3° B', 'city' => 'Villa Ficción', 'province' => 'Provincia Ejemplo'],
                'start' => $s1, 'months' => 24, 'months_words' => 'veinticuatro',
                'rent' => '650000.00', 'rent_text' => 'PESOS SEISCIENTOS CINCUENTA MIL ($ 650.000)', 'currency' => 'ARS', 'payment_day' => 10,
                'adjustment' => ['type' => 'index', 'index' => 'IPC', 'freq' => 4,
                    'text' => 'El alquiler se actualizará cada cuatro (4) meses conforme el Índice de Precios al Consumidor (IPC) publicado por el INDEC, tomando como base el último monto vigente'],
                'deposit' => ['amount' => '650000.00', 'currency' => 'ARS', 'text' => '$ 650.000 (pesos seiscientos cincuenta mil)'],
                'guarantee' => ['type' => 'propietaria', 'text' => 'En garantía del fiel cumplimiento de este contrato, EL GARANTE constituye garantía propietaria sobre el inmueble de su propiedad ubicado en Calle de la Garantía 55, Villa Ficción'],
                'notice' => 30, 'notice_words' => 'treinta',
                'pets' => true,
            ],
            'comercial-usd' => [
                'title' => 'CONTRATO DE LOCACIÓN COMERCIAL',
                'type' => 'comercial',
                'type_clause' => 'destinado exclusivamente a uso comercial (venta minorista de artículos de librería)',
                'signed' => $s2->copy()->subDays(12),
                'parties' => [
                    ['role' => 'locador', 'name' => 'Inversiones Ficticias SA', 'doc_type' => 'CUIT', 'doc' => '30-71555444-1', 'address' => 'Avenida Principal 1200, Villa Ficción', 'label' => 'LA LOCADORA'],
                    ['role' => 'locatario', 'name' => 'Carla Simulada Gómez', 'doc_type' => 'CUIT', 'doc' => '27-28444556-8', 'address' => 'Calle del Comercio 33, Villa Ficción', 'label' => 'LA LOCATARIA'],
                ],
                'property' => ['address' => 'Calle del Comercio Ficticio 1550', 'unit_text' => 'local 4', 'unit' => 'local 4', 'city' => 'Villa Ficción', 'province' => 'Provincia Ejemplo'],
                'start' => $s2, 'months' => 36, 'months_words' => 'treinta y seis',
                'rent' => '1800.00', 'rent_text' => 'DÓLARES ESTADOUNIDENSES MIL OCHOCIENTOS (US$ 1.800)', 'currency' => 'USD', 'payment_day' => 5,
                'adjustment' => ['type' => 'none', 'text' => 'El precio de la locación será fijo e inamovible y no sufrirá ningún ajuste durante toda la vigencia del contrato'],
                'deposit' => ['amount' => '3600.00', 'currency' => 'USD', 'text' => 'US$ 3.600 (dólares estadounidenses tres mil seiscientos)'],
                'guarantee' => ['type' => 'seguro_caucion', 'policy' => 'CAU-2025-004512', 'insurance_end' => $today->copy()->addDays(20)->startOfDay(),
                    'text' => null],
                'notice' => 60, 'notice_words' => 'sesenta',
                'pets' => false,
            ],
            'vivienda-pct' => [
                'title' => 'CONTRATO DE LOCACIÓN DE VIVIENDA',
                'type' => 'vivienda',
                'type_clause' => 'destinado exclusivamente a vivienda familiar',
                'signed' => $s3->copy()->subDays(9),
                'parties' => [
                    ['role' => 'locador', 'name' => 'Diego Ejemplo Sosa', 'doc_type' => 'DNI', 'doc' => '22.333.444', 'address' => 'Calle Imaginaria 77, Villa Ficción', 'label' => 'EL LOCADOR'],
                    ['role' => 'locatario', 'name' => 'Elena Ficción Ruiz', 'doc_type' => 'DNI', 'doc' => '35.666.777', 'address' => 'Calle Imaginaria 80, Villa Ficción', 'label' => 'LA LOCATARIA'],
                    ['role' => 'garante', 'name' => 'Federico Garante Díaz', 'doc_type' => 'DNI', 'doc' => '28.999.000', 'address' => 'Calle Supuesta 12, Villa Ficción', 'label' => 'EL GARANTE'],
                ],
                'property' => ['address' => 'Calle Imaginaria 80', 'unit_text' => 'departamento 2', 'unit' => '2', 'city' => 'Villa Ficción', 'province' => 'Provincia Ejemplo'],
                'start' => $s3, 'months' => 12, 'months_words' => 'doce',
                'rent' => '480000.00', 'rent_text' => 'PESOS CUATROCIENTOS OCHENTA MIL ($ 480.000)', 'currency' => 'ARS', 'payment_day' => 10,
                'adjustment' => ['type' => 'fixed_pct', 'pct' => '8.0000', 'freq' => 3,
                    'text' => 'El alquiler tendrá un incremento del 8 % trimestral, es decir, cada tres (3) meses, aplicado sobre el último monto vigente'],
                'deposit' => ['amount' => '480000.00', 'currency' => 'ARS', 'text' => '$ 480.000 (pesos cuatrocientos ochenta mil)'],
                'guarantee' => ['type' => 'recibo_sueldo', 'text' => 'EL GARANTE se constituye en fiador solidario y acredita sus ingresos mediante recibos de sueldo de los últimos tres meses'],
                'notice' => null,
                'pets' => false,
            ],
            'cochera-icl' => [
                'title' => 'CONTRATO DE LOCACIÓN DE COCHERA',
                'type' => 'cochera',
                'type_clause' => 'destinado exclusivamente a la guarda de un vehículo particular',
                'signed' => $s4->copy()->subDays(8),
                'parties' => [
                    ['role' => 'locador', 'name' => 'Gustavo Ejemplar Luna', 'doc_type' => 'DNI', 'doc' => '18.222.333', 'address' => 'Calle Ficticia 900, Villa Ficción', 'label' => 'EL LOCADOR'],
                    ['role' => 'locatario', 'name' => 'Irene Supuesta Vega', 'doc_type' => 'DNI', 'doc' => '33.444.555', 'address' => 'Calle Ficticia 905, Villa Ficción', 'label' => 'LA LOCATARIA'],
                ],
                'property' => ['address' => 'Calle Ficticia 900', 'unit_text' => 'cochera 12', 'unit' => 'cochera 12', 'city' => 'Villa Ficción', 'province' => 'Provincia Ejemplo'],
                'start' => $s4, 'months' => 12, 'months_words' => 'doce',
                'rent' => '95000.00', 'rent_text' => 'PESOS NOVENTA Y CINCO MIL ($ 95.000)', 'currency' => 'ARS', 'payment_day' => 10,
                'adjustment' => ['type' => 'index', 'index' => 'ICL', 'freq' => 6,
                    'text' => 'El alquiler se ajustará en forma semestral, cada seis (6) meses, según el Índice para Contratos de Locación (ICL) publicado por el Banco Central de la República Argentina'],
                'deposit' => ['amount' => '95000.00', 'currency' => 'ARS', 'text' => '$ 95.000 (pesos noventa y cinco mil)'],
                'guarantee' => null,
                'notice' => 15, 'notice_words' => 'quince',
                'pets' => false,
            ],
        ];

        foreach ($defs as &$d) {
            $d['end'] = $d['start']->copy()->addMonths($d['months'])->subDay();
        }
        unset($d);

        // Adenda del contrato 4: extiende 6 meses y fija un nuevo monto.
        $c4 = $defs['cochera-icl'];
        $defs['cochera-icl']['addendum'] = [
            'signed' => $today->copy()->subDays(15)->startOfDay(),
            'new_end' => $c4['start']->copy()->addMonths(18)->subDay(),
            'effective' => $c4['end']->copy()->addDay(),
            'rent' => '140000.00',
            'rent_text' => 'PESOS CIENTO CUARENTA MIL ($ 140.000)',
        ];

        return $defs;
    }

    /** Datos de la plantilla Blade. */
    public static function viewData(array $d): array
    {
        return [
            'd' => $d,
            'signedText' => 'a los '.$d['signed']->day.' días del mes de '.self::month($d['signed']).' de '.$d['signed']->year,
            'startText' => SpanishText::longDate($d['start']),
            'endText' => SpanishText::longDate($d['end']),
            'insuranceEndText' => isset($d['guarantee']['insurance_end']) ? SpanishText::longDate($d['guarantee']['insurance_end']) : null,
        ];
    }

    public static function addendumViewData(array $d): array
    {
        $a = $d['addendum'];

        return [
            'd' => $d,
            'a' => $a,
            'signedText' => 'a los '.$a['signed']->day.' días del mes de '.self::month($a['signed']).' de '.$a['signed']->year,
            'newEndText' => SpanishText::longDate($a['new_end']),
            'effectiveText' => SpanishText::longDate($a['effective']),
            'originalStartText' => SpanishText::longDate($d['start']),
        ];
    }

    private static function month(Carbon $d): string
    {
        return array_search($d->month, array_filter(SpanishText::MONTHS, fn ($k) => $k !== 'setiembre', ARRAY_FILTER_USE_KEY), true);
    }

    public static function pdf(array $d): string
    {
        return PdfMaker::fromView('samples.contract', self::viewData($d));
    }

    public static function addendumPdf(array $d): string
    {
        return PdfMaker::fromView('samples.addendum', self::addendumViewData($d));
    }

    public static function scannedPdf(): string
    {
        return PdfMaker::scanned([
            'CONTRATO DE LOCACION DE VIVIENDA (COPIA ESCANEADA)',
            'Locador: Juan Escaneado Ficticio  DNI 21.000.111',
            'Locatario: Laura Imagen Ejemplo  DNI 36.222.333',
            'Inmueble: Calle Escaneada 321, Villa Ficcion',
            'Plazo: 24 meses. Alquiler mensual: $ 520.000',
            'Ajuste: ICL cada 6 meses.',
        ]);
    }

    /** Valores esperados de la extracción con el driver fake. */
    public static function fixture(array $d): array
    {
        $fields = [
            'contract_type' => $d['type'],
            'signed_date' => $d['signed']->toDateString(),
            'start_date' => $d['start']->toDateString(),
            'end_date' => $d['end']->toDateString(),
            'duration_months' => $d['months'],
            'rent_amount' => $d['rent'],
            'rent_currency' => $d['currency'],
            'payment_day' => $d['payment_day'],
            'adjustment_type' => $d['adjustment']['type'],
            'adjustment_index' => $d['adjustment']['index'] ?? null,
            'adjustment_frequency_months' => $d['adjustment']['freq'] ?? null,
            'adjustment_pct' => $d['adjustment']['pct'] ?? null,
            'deposit_amount' => $d['deposit']['amount'],
            'deposit_currency' => $d['deposit']['currency'],
            'guarantee_type' => $d['guarantee']['type'] ?? null,
            'insurance_policy_number' => $d['guarantee']['policy'] ?? null,
            'insurance_end_date' => isset($d['guarantee']['insurance_end']) ? $d['guarantee']['insurance_end']->toDateString() : null,
            'notice_days' => $d['notice'],
            'jurisdiction' => 'Villa Ficción',
        ];

        return [
            'fields' => $fields,
            'parties' => array_map(fn ($p) => [
                'role' => $p['role'],
                'full_name' => $p['name'],
                'document_type' => $p['doc_type'],
                'document_number' => \App\Services\ContractWriter::normalizeDocument($p['doc']),
            ], $d['parties']),
            'property' => [
                'address_line' => $d['property']['address'],
                'unit' => $d['property']['unit'],
                'city' => $d['property']['city'],
                'province' => $d['property']['province'],
            ],
        ];
    }

    public static function addendumFixture(array $d): array
    {
        $a = $d['addendum'];

        return ['fields' => [
            'start_date' => $a['effective']->toDateString(),
            'end_date' => $a['new_end']->toDateString(),
            'rent_amount' => $a['rent'],
            'rent_currency' => 'ARS',
        ]];
    }
}
