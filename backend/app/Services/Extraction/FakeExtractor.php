<?php

namespace App\Services\Extraction;

use App\Support\SpanishText;

/**
 * Driver sin IA: reglas y expresiones regulares sobre el texto por página.
 * Pensado para los contratos de ejemplo; siempre devuelve la cita literal.
 */
class FakeExtractor implements ContractExtractor
{
    public function name(): string
    {
        return 'fake';
    }

    public function version(): string
    {
        return 'reglas-1.0';
    }

    public function supportsScanned(): bool
    {
        return false;
    }

    public function extract(ExtractionInput $input): ExtractionOutput
    {
        if ($input->scanned) {
            throw new ExtractionFailed('Documento escaneado: requiere carga manual.');
        }
        $pages = $input->pages;
        $raw = ['warnings' => []];
        $date = SpanishText::dateRegex();
        $money = '(US\$|U\$S|\$)\s*([\d]{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+(?:,\d{1,2})?)';
        $num = '(?:[a-záéíóúñ]+(?:\s+y\s+[a-záéíóúñ]+)?\s*)?\(?(\d{1,3})\)?';

        // Tipo de contrato
        foreach ([
            '/destinad[oa]\s+(?:exclusivamente\s+)?a\s+vivienda[^.]*/iu' => 'vivienda',
            '/(?:destino|uso)\s+comercial[^.]*/iu' => 'comercial',
            '/destinad[oa]\s+(?:exclusivamente\s+)?a\s+(?:la\s+)?guarda\s+de\s+(?:un\s+)?veh[ií]culo[^.]*/iu' => 'cochera',
        ] as $re => $type) {
            if ($m = $this->first($pages, $re)) {
                $raw['contract_type'] = $this->item($type, $m, 0.9);
                break;
            }
        }

        // Fechas
        if ($m = $this->first($pages, '/a\s+los\s+(\d{1,2})\s+d[ií]as\s+del\s+mes\s+de\s+([a-záéíóú]+)\s+de\s+(\d{4})/iu')) {
            $raw['signed_date'] = $this->item(SpanishText::dateFromMatch($m['groups'], 1), $m, 0.85);
        }
        if ($m = $this->first($pages, '/a\s+partir\s+del?\s+(?:d[ií]a\s+)?'.$date.'/iu')) {
            $raw['start_date'] = $this->item(SpanishText::dateFromMatch($m['groups'], 1), $m, 0.92);
        }
        if ($m = $this->first($pages, '/(?:finalizando|venciendo|hasta)\s+el\s+(?:d[ií]a\s+)?'.$date.'/iu')) {
            $raw['end_date'] = $this->item(SpanishText::dateFromMatch($m['groups'], 1), $m, 0.92);
        }
        if ($m = $this->first($pages, '/plazo\s+(?:de\s+(?:la\s+)?locaci[oó]n\s+)?(?:se\s+fija\s+en|ser[aá]\s+de|es\s+de|de)\s+'.$num.'\s+meses/iu')) {
            $raw['duration_months'] = $this->item((int) $m['groups'][1], $m, 0.9);
        }

        // Alquiler
        if ($m = $this->first($pages, '/(?:alquiler|canon\s+locativo)\s+mensual[^.]{0,160}?\('.$money.'\)/iu')
            ?? $this->first($pages, '/(?:alquiler|canon\s+locativo)\s+mensual[^.]{0,160}?'.$money.'/iu')) {
            $raw['rent_amount'] = $this->item($m['groups'][2], $m, 0.93);
            $usd = $m['groups'][1] !== '$' || preg_match('/d[oó]lares/iu', $m['text']);
            $raw['rent_currency'] = $this->item($usd ? 'USD' : 'ARS', $m, 0.93);
        }
        if ($m = $this->first($pages, '/del\s+(?:1|primero|uno)\s+al\s+(\d{1,2})\s+de\s+cada\s+mes/iu')
            ?? $this->first($pages, '/antes\s+del\s+d[ií]a\s+(\d{1,2})\s+de\s+cada\s+mes/iu')) {
            $raw['payment_day'] = $this->item((int) $m['groups'][1], $m, 0.88);
        }

        // Ajuste
        $indexes = [
            'ICL' => '(?:Índice\s+para\s+Contratos\s+de\s+Locaci[oó]n|\bICL\b)',
            'IPC' => '(?:Índice\s+de\s+Precios\s+al\s+Consumidor|\bIPC\b)',
            'CVS' => '(?:Coeficiente\s+de\s+Variaci[oó]n\s+Salarial|\bCVS\b)',
            'CER' => '\bCER\b',
            'UVA' => '\bUVA\b',
            'casa_propia' => 'Casa\s+Propia',
        ];
        $adjFound = false;
        foreach ($indexes as $code => $re) {
            if ($m = $this->first($pages, '/[^.]*(?:ajust|actualiz)[^.]*'.$re.'[^.]*/iu')) {
                $raw['adjustment_type'] = $this->item('index', $m, 0.9);
                $raw['adjustment_index'] = $this->item($code, $m, 0.9);
                $raw['adjustment_text'] = $this->item($this->clip($m['text']), $m, 0.85);
                if ($freq = $this->frequency($m['text'])) {
                    $raw['adjustment_frequency_months'] = $this->item($freq, $m, 0.88);
                }
                $adjFound = true;
                break;
            }
        }
        if (! $adjFound && ($m = $this->first($pages, '/[^.]*(?:incremento|aumento|ajuste)[^.]*?(\d{1,2}(?:,\d{1,2})?)\s*%[^.]*/iu'))) {
            $raw['adjustment_type'] = $this->item('fixed_pct', $m, 0.88);
            $raw['adjustment_pct'] = $this->item(str_replace(',', '.', $m['groups'][1]), $m, 0.88);
            $raw['adjustment_text'] = $this->item($this->clip($m['text']), $m, 0.85);
            if ($freq = $this->frequency($m['text'])) {
                $raw['adjustment_frequency_months'] = $this->item($freq, $m, 0.86);
            }
            $adjFound = true;
        }
        if (! $adjFound && ($m = $this->first($pages, '/[^.]*(?:no\s+(?:sufrir[aá]|tendr[aá])\s+(?:ning[uú]n\s+)?(?:ajuste|actualizaci[oó]n)|fijo\s+e\s+inamovible|sin\s+ajuste)[^.]*/iu'))) {
            $raw['adjustment_type'] = $this->item('none', $m, 0.9);
        }

        // Depósito
        if ($m = $this->first($pages, '/[^.]*dep[oó]sito\s+en\s+garant[ií]a[^.]*?'.$money.'[^.]*/iu')) {
            $raw['deposit_amount'] = $this->item($m['groups'][2], $m, 0.88);
            $raw['deposit_currency'] = $this->item($m['groups'][1] !== '$' ? 'USD' : 'ARS', $m, 0.88);
            $raw['deposit_return_text'] = $this->item($this->clip($m['text']), $m, 0.75);
        }

        // Garantía
        foreach ([
            'seguro_caucion' => '/[^.]*seguro\s+de\s+cauci[oó]n[^.]*/iu',
            'propietaria' => '/[^.]*garant[ií]a\s+propietaria[^.]*/iu',
            'recibo_sueldo' => '/[^.]*recibos?\s+de\s+sueldo[^.]*/iu',
            'fianza_personal' => '/[^.]*fianza\s+personal[^.]*/iu',
        ] as $type => $re) {
            if ($m = $this->first($pages, $re)) {
                $raw['guarantee_type'] = $this->item($type, $m, 0.88);
                $raw['guarantee_text'] = $this->item($this->clip($m['text']), $m, 0.8);
                break;
            }
        }
        if ($m = $this->first($pages, '/p[oó]liza\s+(?:N[°º]|n[uú]mero|nro\.?)\s*([A-Z0-9][A-Z0-9\-\/]{3,40})/u')) {
            $raw['insurance_policy_number'] = $this->item($m['groups'][1], $m, 0.9);
        }
        if ($m = $this->first($pages, '/p[oó]liza[^.]{0,200}?vigencia\s+hasta\s+el\s+(?:d[ií]a\s+)?'.$date.'/iu')) {
            $raw['insurance_end_date'] = $this->item(SpanishText::dateFromMatch($m['groups'], 1), $m, 0.88);
        }

        // Rescisión y preaviso
        if ($m = $this->first($pages, '/preaviso\s+(?:m[ií]nimo\s+|fehaciente\s+|escrito\s+)?de\s+'.$num.'\s+d[ií]as/iu')) {
            $raw['notice_days'] = $this->item((int) $m['groups'][1], $m, 0.9);
        }
        if ($m = $this->first($pages, '/[^.]*rescindir[^.]*/iu')) {
            $raw['early_termination_text'] = $this->item($this->clip($m['text']), $m, 0.75);
        }
        if ($m = $this->first($pages, '/[^.]*indemnizaci[oó]n[^.]*/iu')) {
            $raw['early_termination_penalty_text'] = $this->item($this->clip($m['text']), $m, 0.7);
        }

        // Otros
        if ($m = $this->first($pages, '/[^.]*inter[eé]s(?:es)?\s+punitorio[^.]*/iu')) {
            $raw['late_interest_text'] = $this->item($this->clip($m['text']), $m, 0.75);
        }
        if ($m = $this->first($pages, '/[^.]*expensas[^.]*/iu')) {
            $raw['expenses_text'] = $this->item($this->clip($m['text']), $m, 0.75);
        }
        if ($m = $this->first($pages, '/tribunales\s+ordinarios\s+de\s+([^,.;]+)/iu')) {
            $raw['jurisdiction'] = $this->item(trim($m['groups'][1]), $m, 0.85);
        }
        if ($m = $this->first($pages, '/[^.]*(?:mascotas|subalquil|subarrend)[^.]*/iu')) {
            $raw['special_clauses_text'] = $this->item($this->clip($m['text']), $m, 0.7);
        }

        // Partes: "Nombre, DNI 20.123.456, ..., en adelante LA LOCADORA"
        $raw['parties'] = [];
        $roles = ['LOCADOR' => 'locador', 'LOCADORA' => 'locador', 'LOCATARIO' => 'locatario', 'LOCATARIA' => 'locatario',
            'GARANTE' => 'garante', 'FIADOR' => 'garante', 'FIADORA' => 'garante'];
        foreach ($pages as $n => $text) {
            if (preg_match_all('/([A-ZÁÉÍÓÚÑ][^,;:\n]{3,80}?),\s+(DNI|CUIT|CUIL)\s*(?:N[°º]\s*)?([\d][\d\.\-]{6,13}\d)[^;]*?en\s+adelante\s+(?:denominad[oa]\s+)?[“"]?(?:EL|LA)\s+(LOCADORA|LOCADOR|LOCATARIA|LOCATARIO|GARANTE|FIADORA|FIADOR)/u', $text, $all, PREG_SET_ORDER)) {
                foreach ($all as $p) {
                    $name = trim(preg_replace('/^(?:entre|y|el\s+señor|la\s+señora|por\s+una\s+parte|por\s+la\s+otra)\s+/iu', '', trim($p[1])));
                    $raw['parties'][] = [
                        'role' => $roles[$p[4]],
                        'full_name' => $this->flat($name),
                        'kind' => preg_match('/\b(S\.?A\.?|S\.?R\.?L\.?|S\.?A\.?S\.?)\s*$/u', $name) || ($p[2] === 'CUIT' && str_starts_with($p[3], '3')) ? 'company' : 'person',
                        'document_type' => $p[2],
                        'document_number' => $p[3],
                        'page' => $n,
                        'quote' => $this->clip($p[0]),
                        'confidence' => 0.88,
                    ];
                }
            }
        }

        // Inmueble
        if ($m = $this->first($pages, '/inmueble\s+(?:ubicad[oa]|sito)\s+en\s+(?:la\s+)?([^,]+?)(?:,\s+((?:piso|departamento|depto\.?|unidad|cochera|local)\s*[^,]+))?,\s+(?:de\s+la\s+)?(?:ciudad|localidad)\s+de\s+([^,.]+)(?:,\s+(?:provincia\s+de\s+)?([^,.]+))?/iu')) {
            $g = $m['groups'];
            $raw['property'] = [
                'address_line' => $this->flat($g[1]),
                'unit' => ! empty($g[2]) ? trim(preg_replace('/^(?:piso|departamento|depto\.?)\s*/iu', '', $g[2])) : null,
                'city' => $this->flat($g[3]),
                'province' => ! empty($g[4]) ? $this->flat($g[4]) : null,
                'page' => $m['page'],
                'quote' => $this->clip($m['text']),
                'confidence' => 0.85,
            ];
        } else {
            $raw['property'] = null;
        }

        if (! isset($raw['start_date']) && ! isset($raw['end_date'])) {
            $raw['warnings'][] = 'No se encontraron las fechas del contrato: revisalas a mano.';
        }

        return ExtractionSchema::parse($raw);
    }

    /** Frecuencia en meses a partir de un texto. */
    private function frequency(string $text): ?int
    {
        if (preg_match('/cada\s+((?:[a-záéíóúñ]+\s*)?\(?\d{1,2}\)?|[a-záéíóúñ]+)\s+meses/iu', $text, $m)) {
            return SpanishText::number($m[1]);
        }
        foreach (['mensual' => 1, 'bimestral' => 2, 'trimestral' => 3, 'cuatrimestral' => 4, 'semestral' => 6, 'anual' => 12] as $w => $n) {
            if (preg_match('/\b'.$w.'(?:mente|es)?\b/iu', $text)) {
                return $n;
            }
        }

        return null;
    }

    /**
     * Primer match en las páginas, con página, texto literal y grupos.
     *
     * @return array{page:int, text:string, groups:array}|null
     */
    private function first(array $pages, string $re): ?array
    {
        foreach ($pages as $n => $text) {
            if (preg_match($re, $text, $m)) {
                return ['page' => $n, 'text' => trim($m[0]), 'groups' => $m];
            }
        }

        return null;
    }

    private function item(mixed $value, array $m, float $confidence): array
    {
        if (is_string($value)) {
            $value = $this->flat($value);
        }

        return ['value' => $value, 'page' => $m['page'], 'quote' => $this->clip($m['text']), 'confidence' => $confidence];
    }

    /** Colapsa espacios y saltos de línea (para valores, no para citas). */
    private function flat(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
    }

    private function clip(string $s): string
    {
        $s = trim($s);

        return mb_strlen($s) > 400 ? mb_substr($s, 0, 400) : $s;
    }
}
