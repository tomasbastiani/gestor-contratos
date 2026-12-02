<?php

namespace App\Services;

use App\Models\Contract;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Renovación: contrato nuevo con parent_contract_id y los datos copiados.
 * Las fechas nuevas quedan como sugerencias para que una persona las valide.
 * Al activarla, el contrato anterior pasa a "renewed".
 */
class RenewalService
{
    public function __construct(private ContractWriter $writer)
    {
    }

    public function renew(Contract $parent, int $userId): Contract
    {
        if (! in_array($parent->status, ['active', 'ending_soon', 'expired'], true)) {
            throw ValidationException::withMessages(['status' => 'Solo se pueden renovar contratos activos, por vencer o vencidos.']);
        }
        if ($parent->children()->where('relation', 'renewal')->whereNotIn('status', ['terminated'])->exists()) {
            throw ValidationException::withMessages(['status' => 'Este contrato ya tiene una renovación cargada.']);
        }

        return DB::transaction(function () use ($parent, $userId) {
            $parent->loadMissing('parties');
            $renewal = Contract::create([
                'company_id' => $parent->company_id,
                'status' => 'draft',
                'relation' => 'renewal',
                'parent_contract_id' => $parent->id,
                'responsible_user_id' => $parent->responsible_user_id,
                'extractor_driver' => 'manual',
            ]);
            $renewal->statusHistory()->create(['user_id' => $userId, 'to_status' => 'draft', 'comment' => "Renovación del contrato #{$parent->id}"]);

            // Se copian los datos validados, salvo fechas y montos del período anterior.
            $copy = [];
            foreach (Contract::DATA_FIELDS as $f) {
                if (in_array($f, ['signed_date', 'start_date', 'end_date', 'first_adjustment_date', 'insurance_end_date', 'insurance_policy_number'], true)) {
                    continue;
                }
                $v = $this->writer->currentValue($parent, $f);
                if ($v !== null) {
                    $copy[$f] = $v;
                }
            }
            $parties = $parent->parties->map(fn ($p) => [
                'role' => $p->pivot->role, 'full_name' => $p->full_name, 'kind' => $p->kind,
                'document_type' => $p->document_type, 'document_number' => $p->document_number,
            ])->all();
            $this->writer->applyUserValues($renewal, $copy, $parties, $parent->property_id ? ['id' => $parent->property_id] : null, $userId);

            // Fechas propuestas: desde el día siguiente al fin, por el mismo plazo. Requieren validación.
            if ($parent->end_date) {
                $start = Carbon::parse($parent->end_date->toDateString())->addDay();
                $months = $parent->duration_months ?: max(1, Carbon::parse($parent->start_date)->diffInMonths($start));
                $end = $start->copy()->addMonthsNoOverflow($months)->subDay();
                foreach (['start_date' => $start, 'end_date' => $end] as $field => $date) {
                    $renewal->assertions()->create([
                        'field' => $field,
                        'value' => ['v' => $date->toDateString()],
                        'value_display' => $date->format('d/m/Y'),
                        'source' => 'rule',
                        'status' => 'suggested',
                        'confidence' => 0.5,
                        'quote_verified' => false,
                    ]);
                }
            }
            $renewal->setStatus('to_validate', $userId, 'Revisá y validá las fechas de la renovación');

            return $renewal->fresh();
        });
    }
}
