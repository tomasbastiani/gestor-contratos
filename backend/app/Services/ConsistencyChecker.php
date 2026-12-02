<?php

namespace App\Services;

use App\Models\Assertion;
use App\Models\Contract;
use App\Support\FieldSchema;
use Brick\Math\BigDecimal;
use Carbon\Carbon;

/**
 * Reglas deterministas de consistencia. Generan advertencias, no bloqueos.
 */
class ConsistencyChecker
{
    /**
     * Valores efectivos: el aceptado si existe; si no, el sugerido (no rechazado).
     *
     * @return array{fields: array, parties: array}
     */
    public function effectiveValues(Contract $contract): array
    {
        $contract->loadMissing(['assertions', 'parties']);
        $fields = [];
        foreach (Contract::DATA_FIELDS as $f) {
            $v = $contract->{$f};
            $fields[$f] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d') : $v;
        }
        $byField = $contract->assertions->where('status', '!=', 'rejected')->sortBy('id')->groupBy('field');
        foreach ($byField as $field => $items) {
            if (! FieldSchema::has($field)) {
                continue;
            }
            /** @var Assertion|null $accepted */
            $accepted = $items->filter->isAccepted()->last();
            $pick = $accepted ?? $items->last();
            if ($fields[$field] === null || $accepted) {
                $fields[$field] = $pick->rawValue();
            }
        }

        // Partes: las aserciones no rechazadas (sugeridas o aceptadas) y las vinculadas sin aserción.
        $parties = [];
        foreach ($contract->assertions as $a) {
            if (str_starts_with($a->field, 'parties[') && $a->status !== 'rejected' && is_array($a->rawValue())) {
                $parties[] = $a->rawValue();
            }
        }
        if (! $parties) {
            $parties = $contract->parties->map(fn ($p) => ['role' => $p->pivot->role, 'full_name' => $p->full_name, 'document_number' => $p->document_number])->all();
        }

        return ['fields' => $fields, 'parties' => $parties];
    }

    /** @return string[] */
    public function check(Contract $contract): array
    {
        ['fields' => $f, 'parties' => $parties] = $this->effectiveValues($contract);

        return $this->checkValues($f, $parties);
    }

    /** @return string[] */
    public function checkValues(array $f, array $parties): array
    {
        $w = [];
        $start = ! empty($f['start_date']) ? Carbon::parse($f['start_date']) : null;
        $end = ! empty($f['end_date']) ? Carbon::parse($f['end_date']) : null;

        if ($start && $end && $end->lt($start)) {
            $w[] = 'La fecha de fin es anterior a la fecha de inicio.';
        }
        if ($start && $end && ! empty($f['duration_months']) && $end->gte($start)) {
            // Meses entre inicio y el día siguiente al fin (un contrato del 01/03 al 28/02 dura 12 meses).
            $months = $start->diffInMonths($end->copy()->addDay());
            $tolerance = (int) config('contracts.duration_tolerance_months', 1);
            if (abs($months - (int) $f['duration_months']) > $tolerance) {
                $w[] = "El plazo indicado ({$f['duration_months']} meses) no coincide con las fechas ($months meses).";
            }
        }
        if (isset($f['payment_day']) && $f['payment_day'] !== null && ((int) $f['payment_day'] < 1 || (int) $f['payment_day'] > 31)) {
            $w[] = 'El día de pago está fuera de rango (1 a 31).';
        }
        if (($f['adjustment_type'] ?? null) === 'index' && empty($f['adjustment_frequency_months'])) {
            $w[] = 'El ajuste es por índice pero no tiene frecuencia.';
        }
        if (($f['adjustment_type'] ?? null) === 'index' && empty($f['adjustment_index'])) {
            $w[] = 'El ajuste es por índice pero no se indicó cuál.';
        }
        if (($f['adjustment_type'] ?? null) === 'fixed_pct' && (empty($f['adjustment_pct']) || empty($f['adjustment_frequency_months']))) {
            $w[] = 'El ajuste es por porcentaje fijo pero falta el porcentaje o la frecuencia.';
        }
        if (isset($f['rent_amount']) && $f['rent_amount'] !== null && BigDecimal::of((string) $f['rent_amount'])->isZero()) {
            $w[] = 'El monto del alquiler es 0.';
        }

        $doc = fn ($p) => ! empty($p['document_number']) ? preg_replace('/\D/', '', $p['document_number']) : null;
        $name = fn ($p) => QuoteVerifier::normalize($p['full_name'] ?? '');
        $locadores = array_filter($parties, fn ($p) => ($p['role'] ?? null) === 'locador');
        $locatarios = array_filter($parties, fn ($p) => ($p['role'] ?? null) === 'locatario');
        foreach ($locadores as $a) {
            foreach ($locatarios as $b) {
                if (($doc($a) && $doc($a) === $doc($b)) || ($name($a) !== '' && $name($a) === $name($b))) {
                    $w[] = 'El locador y el locatario son la misma persona.';
                    break 2;
                }
            }
        }

        return array_values(array_unique($w));
    }
}
