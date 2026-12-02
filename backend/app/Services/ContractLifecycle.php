<?php

namespace App\Services;

use App\Models\Contract;
use Carbon\Carbon;

/**
 * Reacciones a cambios del contrato: generación de eventos y estados automáticos.
 */
class ContractLifecycle
{
    public function __construct(private EventGenerator $events)
    {
    }

    public function contractActivated(Contract $contract): void
    {
        $this->events->regenerate($contract);
        $this->refreshStatus($contract);
    }

    /** @param  string[]  $fields */
    public function fieldsChanged(Contract $contract, array $fields, ?int $userId = null): void
    {
        if ($contract->relation === 'addendum' || ! in_array($contract->status, ['active', 'ending_soon', 'expired'], true)) {
            return;
        }
        if (array_intersect($fields, Contract::EVENT_FIELDS)) {
            $this->events->regenerate($contract);
            // Un cambio de fecha de fin puede reactivar un contrato vencido.
            if ($contract->status === 'expired' && $contract->end_date && $contract->end_date->gte(Carbon::today())) {
                $contract->setStatus('active', $userId, 'Nueva fecha de fin');
            }
            $this->refreshStatus($contract, $userId);
        }
    }

    /**
     * Pasa a "ending_soon" cuando falta ≤ el mayor aviso de vencimiento, y a
     * "expired" cuando pasó la fecha de fin sin acción.
     */
    public function refreshStatus(Contract $contract, ?int $userId = null, ?Carbon $today = null): void
    {
        if (! in_array($contract->status, Contract::LIVE_STATUSES, true) || ! $contract->end_date || $contract->relation === 'addendum') {
            return;
        }
        $today ??= Carbon::today();
        $contract->loadMissing('company');
        $offsets = $contract->company->alertOffsets('end_of_contract');
        $window = $offsets ? max($offsets) : 0;
        $days = $today->diffInDays($contract->end_date, false);

        $target = match (true) {
            $days < 0 => 'expired',
            $days <= $window => 'ending_soon',
            default => 'active',
        };
        if ($target !== $contract->status) {
            $comment = match ($target) {
                'expired' => 'Pasó la fecha de fin sin renovación ni rescisión',
                'ending_soon' => "Faltan $days días para el vencimiento",
                default => 'Fecha de fin fuera de la ventana de aviso',
            };
            $contract->setStatus($target, $userId, $comment);
        }
    }
}
