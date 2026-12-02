<?php

namespace App\Services;

use App\Models\Contract;
use App\Support\Labels;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Calcula las fechas importantes de un contrato a partir de sus datos validados.
 * Determinista: la IA nunca calcula fechas.
 */
class EventGenerator
{
    /**
     * Eventos calculados (sin guardar).
     *
     * @return array<int, array{type:string, due_date:string, title:string, details:array}>
     */
    public function compute(Contract $contract): array
    {
        $contract->loadMissing(['property', 'parties']);
        $start = $contract->start_date ? Carbon::parse($contract->start_date->toDateString()) : null;
        $end = $contract->end_date ? Carbon::parse($contract->end_date->toDateString()) : null;
        $label = $contract->label();
        $tenant = $contract->partiesByRole('locatario')->first()?->full_name ?? $label;
        $events = [];

        if ($end) {
            $events[] = $this->event('end_of_contract', $end, "Vence el contrato de $label", []);

            if ($contract->notice_days !== null) {
                $notice = $end->copy()->subDays((int) $contract->notice_days);
                $events[] = $this->event('notice_deadline', $notice, "Último día para el preaviso ({$contract->notice_days} días) – $label", ['notice_days' => $contract->notice_days]);
            }

            $events[] = $this->event('deposit_return', $end, "Devolución del depósito – $label", [
                'amount' => $contract->deposit_amount,
                'currency' => $contract->deposit_currency ?? $contract->rent_currency,
            ]);
        }

        foreach ($this->adjustmentDates($contract) as $i => $date) {
            $freq = (int) $contract->adjustment_frequency_months;
            $what = $contract->adjustment_type === 'index'
                ? 'Ajuste '.Labels::enum('adjustment_index', (string) $contract->adjustment_index)
                : 'Ajuste '.rtrim(rtrim(str_replace('.', ',', (string) $contract->adjustment_pct), '0'), ',').' %';
            $events[] = $this->event('adjustment_due', $date, "$what (cada $freq ".($freq === 1 ? 'mes' : 'meses').") – $tenant", [
                'number' => $i + 1,
                'adjustment_type' => $contract->adjustment_type,
                'index' => $contract->adjustment_index,
                'pct' => $contract->adjustment_pct,
                'frequency_months' => $freq,
            ]);
        }

        if ($contract->insurance_end_date) {
            $policy = $contract->insurance_policy_number ? " {$contract->insurance_policy_number}" : '';
            $events[] = $this->event('insurance_expiry', Carbon::parse($contract->insurance_end_date->toDateString()), "Vence la póliza$policy – $label", []);
        }

        usort($events, fn ($a, $b) => [$a['due_date'], $a['type']] <=> [$b['due_date'], $b['type']]);

        return $events;
    }

    /**
     * Fechas de ajuste: cada N meses desde el primer ajuste (o inicio + N) hasta antes del fin.
     * Si el día no existe en el mes, se usa el último día del mes.
     *
     * @return Carbon[]
     */
    public function adjustmentDates(Contract $contract): array
    {
        $freq = (int) $contract->adjustment_frequency_months;
        if (! in_array($contract->adjustment_type, ['index', 'fixed_pct'], true) || $freq < 1 || ! $contract->start_date || ! $contract->end_date) {
            return [];
        }
        $start = Carbon::parse($contract->start_date->toDateString());
        $end = Carbon::parse($contract->end_date->toDateString());
        // Cada fecha se calcula desde la base (no acumulando), para no perder el día 31.
        if ($contract->first_adjustment_date) {
            $base = Carbon::parse($contract->first_adjustment_date->toDateString());
            $offset = 0;
        } else {
            $base = $start;
            $offset = 1;
        }

        $dates = [];
        for ($k = $offset; $k < 600; $k++) {
            $d = $base->copy()->addMonthsNoOverflow($k * $freq);
            if ($d->gte($end)) {
                break;
            }
            $dates[] = $d;
        }

        return $dates;
    }

    /**
     * Regenera los eventos: borra los pendientes futuros y crea los que falten,
     * sin tocar los hechos ni los descartados.
     */
    public function regenerate(Contract $contract): void
    {
        $today = Carbon::today()->toDateString();
        DB::transaction(function () use ($contract, $today) {
            $contract->events()->where('status', 'pending')->whereDate('due_date', '>=', $today)->delete();
            $existing = $contract->events()->get()->map(fn ($e) => $e->type.'|'.$e->due_date->toDateString())->all();
            foreach ($this->compute($contract) as $e) {
                if (in_array($e['type'].'|'.$e['due_date'], $existing, true)) {
                    continue;
                }
                $contract->events()->create($e + ['status' => 'pending']);
            }
        });
        $contract->unsetRelation('events');
    }

    private function event(string $type, Carbon $date, string $title, array $details): array
    {
        return [
            'type' => $type,
            'due_date' => $date->toDateString(),
            'title' => mb_substr($title, 0, 255),
            'details' => $details,
        ];
    }

    public static function typeLabel(string $type): string
    {
        return Labels::EVENT_TYPES[$type] ?? $type;
    }
}
