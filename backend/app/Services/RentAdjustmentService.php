<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\ContractEvent;
use App\Models\RentHistory;
use App\Models\UsageEvent;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Registro de ajustes del alquiler. Cálculo determinista con brick/math
 * (nunca float). El MVP no descarga índices: el usuario carga los valores.
 */
class RentAdjustmentService
{
    public const INDEX_REMINDER = 'Consultá el valor oficial del índice en la fuente correspondiente.';

    /**
     * Calcula el nuevo monto propuesto.
     *
     * @param  array{method?:string, pct?:mixed, index_from?:mixed, index_to?:mixed, amount?:mixed}  $p
     * @return array{current:string, currency:string, new_amount:string, pct_applied:?string, method:string, reminder:?string}
     */
    public function preview(Contract $contract, array $p): array
    {
        if ($contract->rent_amount === null) {
            throw ValidationException::withMessages(['rent_amount' => 'El contrato no tiene monto vigente.']);
        }
        $current = BigDecimal::of($contract->rent_amount);
        $method = $p['method'] ?? match ($contract->adjustment_type) {
            'fixed_pct' => 'fixed_pct',
            'index' => 'index',
            default => 'amount',
        };

        switch ($method) {
            case 'fixed_pct':
                $pct = $this->decimal($p['pct'] ?? $contract->adjustment_pct, 'pct', 'Indicá el porcentaje.');
                $new = $current->multipliedBy(BigDecimal::one()->plus($pct->dividedBy(100, 10, RoundingMode::HALF_UP)))
                    ->toScale(2, RoundingMode::HALF_UP);
                $pctApplied = $pct;
                break;
            case 'index':
                if (isset($p['pct']) && $p['pct'] !== '' && $p['pct'] !== null && empty($p['index_from'])) {
                    // Porcentaje publicado del índice.
                    $pct = $this->decimal($p['pct'], 'pct', 'Indicá el porcentaje.');
                    $new = $current->multipliedBy(BigDecimal::one()->plus($pct->dividedBy(100, 10, RoundingMode::HALF_UP)))
                        ->toScale(2, RoundingMode::HALF_UP);
                    $pctApplied = $pct;
                    break;
                }
                $from = $this->decimal($p['index_from'] ?? null, 'index_from', 'Indicá el valor del índice al inicio del período.');
                $to = $this->decimal($p['index_to'] ?? null, 'index_to', 'Indicá el valor del índice al final del período.');
                if ($from->isZero() || $from->isNegative()) {
                    throw ValidationException::withMessages(['index_from' => 'El valor inicial del índice debe ser mayor que 0.']);
                }
                // nuevo = vigente × (final / inicial), redondeado a 2 decimales.
                $new = $current->multipliedBy($to)->dividedBy($from, 2, RoundingMode::HALF_UP);
                $pctApplied = $to->dividedBy($from, 10, RoundingMode::HALF_UP)->minus(1)->multipliedBy(100)->toScale(4, RoundingMode::HALF_UP);
                break;
            default:
                $new = $this->decimal($p['amount'] ?? null, 'amount', 'Indicá el nuevo monto.')->toScale(2, RoundingMode::HALF_UP);
                $pctApplied = $current->isZero() ? null
                    : $new->dividedBy($current, 10, RoundingMode::HALF_UP)->minus(1)->multipliedBy(100)->toScale(4, RoundingMode::HALF_UP);
                $method = 'amount';
        }

        if ($new->isNegative() || $new->isZero()) {
            throw ValidationException::withMessages(['amount' => 'El nuevo monto debe ser mayor que 0.']);
        }

        return [
            'current' => (string) $current->toScale(2),
            'currency' => (string) $contract->rent_currency,
            'new_amount' => (string) $new,
            'pct_applied' => $pctApplied !== null ? (string) $pctApplied->toScale(4, RoundingMode::HALF_UP) : null,
            'method' => $method,
            'reminder' => $method === 'index' ? self::INDEX_REMINDER : null,
        ];
    }

    /**
     * Registra el ajuste: historial, evento hecho y monto vigente actualizado.
     */
    public function record(Contract $contract, array $p, int $userId): RentHistory
    {
        if (! $contract->isLive() && $contract->status !== 'expired') {
            throw ValidationException::withMessages(['status' => 'Solo se registran ajustes en contratos vigentes.']);
        }
        $calc = $this->preview($contract, $p);
        $event = null;
        if (! empty($p['contract_event_id'])) {
            $event = $contract->events()->where('id', $p['contract_event_id'])->where('type', 'adjustment_due')->first();
            if (! $event) {
                throw ValidationException::withMessages(['contract_event_id' => 'El evento de ajuste no corresponde a este contrato.']);
            }
        }
        $validFrom = ! empty($p['valid_from']) ? Carbon::parse($p['valid_from'])->toDateString()
            : ($event?->due_date->toDateString() ?? Carbon::today()->toDateString());

        return DB::transaction(function () use ($contract, $p, $calc, $event, $validFrom, $userId) {
            $row = RentHistory::create([
                'contract_id' => $contract->id,
                'amount' => $calc['new_amount'],
                'currency' => $calc['currency'],
                'valid_from' => $validFrom,
                'reason' => 'adjustment',
                'index_name' => $calc['method'] === 'index' ? $contract->adjustment_index : null,
                'index_from_value' => $calc['method'] === 'index' && ! empty($p['index_from']) ? (string) $this->decimal($p['index_from'], 'index_from', '') : null,
                'index_to_value' => $calc['method'] === 'index' && ! empty($p['index_to']) ? (string) $this->decimal($p['index_to'], 'index_to', '') : null,
                'pct_applied' => $calc['pct_applied'],
                'notes' => $p['notes'] ?? null,
                'contract_event_id' => $event?->id,
                'created_by' => $userId,
            ]);
            $contract->rent_amount = $calc['new_amount'];
            $contract->save();

            if ($event) {
                $event->update(['status' => 'done', 'done_by' => $userId, 'done_at' => now(), 'notes' => 'Ajuste registrado: '.\App\Support\Money::format($calc['new_amount'], $calc['currency'])]);
            }
            UsageEvent::record($contract->company_id, $userId, 'ADJUSTMENT_RECORDED', ['contract_id' => $contract->id, 'method' => $calc['method']]);

            return $row;
        });
    }

    private function decimal(mixed $v, string $field, string $message): BigDecimal
    {
        if ($v === null || $v === '') {
            throw ValidationException::withMessages([$field => $message]);
        }
        try {
            return \App\Support\FieldSchema::decimal($v);
        } catch (\Throwable) {
            throw ValidationException::withMessages([$field => 'Número inválido.']);
        }
    }

    /** Próximo evento de ajuste pendiente. */
    public function nextPendingEvent(Contract $contract): ?ContractEvent
    {
        return $contract->events()->where('type', 'adjustment_due')->where('status', 'pending')->orderBy('due_date')->first();
    }
}
