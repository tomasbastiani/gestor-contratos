<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\RentHistory;
use App\Models\UsageEvent;
use App\Support\FieldSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Campos críticos y activación. Un contrato no pasa a "active" sin sus campos
 * críticos validados o corregidos por una persona.
 */
class ContractActivator
{
    /** Campos que una adenda puede modificar en el contrato padre. */
    public const ADDENDUM_FIELDS = [
        'end_date', 'duration_months', 'rent_amount', 'rent_currency', 'notice_days',
        'adjustment_type', 'adjustment_index', 'adjustment_frequency_months', 'adjustment_pct', 'first_adjustment_date',
        'deposit_amount', 'deposit_currency', 'insurance_policy_number', 'insurance_end_date', 'payment_day',
    ];

    public function __construct(private ContractWriter $writer, private ContractLifecycle $lifecycle)
    {
    }

    /**
     * Estado de cada campo crítico.
     *
     * @return array<int, array{key:string, label:string, ok:bool}>
     */
    public function criticalStatus(Contract $contract): array
    {
        $contract->loadMissing(['company', 'assertions', 'parties']);

        if ($contract->relation === 'addendum') {
            $accepted = $this->acceptedFields($contract);
            $changes = array_intersect(array_keys(array_filter($accepted, fn ($v) => $v !== null)), self::ADDENDUM_FIELDS);

            return [[
                'key' => 'addendum.changes',
                'label' => 'Al menos un cambio validado (nueva fecha de fin, nuevo monto, etc.)',
                'ok' => count($changes) > 0,
            ]];
        }

        $accepted = $this->acceptedFields($contract);
        $critical = $contract->company->criticalFields();
        if (in_array('adjustment_type', $critical, true)) {
            $type = $contract->adjustment_type;
            if ($type === 'index') {
                $critical = array_merge($critical, ['adjustment_index', 'adjustment_frequency_months']);
            } elseif ($type === 'fixed_pct') {
                $critical = array_merge($critical, ['adjustment_pct', 'adjustment_frequency_months']);
            }
        }

        $out = [];
        foreach (array_values(array_unique($critical)) as $key) {
            if (str_starts_with($key, 'parties.')) {
                $role = substr($key, 8);
                $out[] = ['key' => $key, 'label' => ucfirst($role).' (al menos uno)', 'ok' => $contract->parties->contains(fn ($p) => $p->pivot->role === $role)];
            } elseif ($key === 'property.address_line') {
                $out[] = ['key' => $key, 'label' => 'Inmueble (dirección)', 'ok' => $contract->property_id !== null];
            } else {
                $ok = array_key_exists($key, $accepted)
                    && ($accepted[$key] !== null || ! in_array($key, FieldSchema::REQUIRED_VALUE, true));
                $out[] = ['key' => $key, 'label' => FieldSchema::label($key), 'ok' => $ok];
            }
        }

        return $out;
    }

    /** @return string[] etiquetas de los campos críticos faltantes */
    public function missing(Contract $contract): array
    {
        return array_values(array_map(fn ($c) => $c['label'], array_filter($this->criticalStatus($contract), fn ($c) => ! $c['ok'])));
    }

    /** Último valor aceptado por campo simple. */
    public function acceptedFields(Contract $contract): array
    {
        $out = [];
        foreach ($contract->assertions->sortBy('id') as $a) {
            if (FieldSchema::has($a->field) && $a->isAccepted()) {
                $out[$a->field] = $a->rawValue();
            }
        }

        return $out;
    }

    public function activate(Contract $contract, int $userId): Contract
    {
        if (! in_array($contract->status, ['draft', 'to_validate'], true)) {
            throw ValidationException::withMessages(['status' => 'Solo se pueden activar contratos pendientes de validación.']);
        }
        $missing = $this->missing($contract);
        if ($missing) {
            throw ValidationException::withMessages(['critical' => 'Faltan campos críticos: '.implode(', ', $missing).'.']);
        }

        return $contract->relation === 'addendum'
            ? $this->applyAddendum($contract, $userId)
            : $this->activateContract($contract, $userId);
    }

    private function activateContract(Contract $contract, int $userId): Contract
    {
        DB::transaction(function () use ($contract, $userId) {
            $contract->activated_at = now();
            $contract->activated_by = $userId;
            $contract->save();
            $this->writer->syncInitialRent($contract, $userId);
            $contract->setStatus('active', $userId, 'Contrato activado');

            if ($contract->relation === 'renewal' && $contract->parent && $contract->parent->status !== 'renewed') {
                $contract->parent->setStatus('renewed', $userId, "Renovado por el contrato #{$contract->id}");
                $contract->parent->events()->where('status', 'pending')->where('type', '!=', 'deposit_return')
                    ->update(['status' => 'dismissed', 'notes' => 'Contrato renovado']);
            }
            $this->lifecycle->contractActivated($contract->fresh());
        });
        UsageEvent::record($contract->company_id, $userId, 'CONTRACT_VALIDATED', ['contract_id' => $contract->id]);

        return $contract->fresh();
    }

    /** Aplica al contrato padre los cambios validados de la adenda. */
    private function applyAddendum(Contract $addendum, int $userId): Contract
    {
        $parent = $addendum->parent;
        if (! $parent) {
            throw ValidationException::withMessages(['parent' => 'La adenda no está asociada a un contrato.']);
        }
        $changes = array_filter(
            array_intersect_key($this->acceptedFields($addendum), array_flip(self::ADDENDUM_FIELDS)),
            fn ($v) => $v !== null
        );

        DB::transaction(function () use ($addendum, $parent, $changes, $userId) {
            $before = [];
            foreach ($changes as $field => $value) {
                $before[$field] = $this->writer->currentValue($parent, $field);
            }
            $rentChanged = isset($changes['rent_amount']);
            $parent->fill(array_diff_key($changes, ['rent_amount' => 1]));
            $parent->save();

            if ($rentChanged) {
                $currency = $changes['rent_currency'] ?? $parent->rent_currency;
                $from = $this->acceptedFields($addendum)['start_date'] ?? $addendum->signed_date?->toDateString() ?? now()->toDateString();
                RentHistory::create([
                    'contract_id' => $parent->id,
                    'amount' => $changes['rent_amount'],
                    'currency' => $currency,
                    'valid_from' => $from,
                    'reason' => 'addendum',
                    'notes' => "Adenda #{$addendum->id}",
                    'created_by' => $userId,
                ]);
                $parent->rent_amount = $changes['rent_amount'];
                $parent->rent_currency = $currency;
                $parent->save();
            }

            $summary = collect($changes)->map(fn ($v, $f) => FieldSchema::label($f).': '.FieldSchema::display($f, $v, $parent->rent_currency))->implode('; ');
            $parent->statusHistory()->create([
                'user_id' => $userId, 'from_status' => $parent->status, 'to_status' => $parent->status,
                'comment' => mb_substr("Adenda #{$addendum->id} aplicada. $summary", 0, 255),
            ]);
            $parent->notes()->create(['user_id' => $userId, 'body' => "Adenda #{$addendum->id} aplicada.\n$summary"]);

            $addendum->activated_at = now();
            $addendum->activated_by = $userId;
            $addendum->save();
            $addendum->setStatus('active', $userId, 'Adenda aplicada al contrato #'.$parent->id);

            $this->lifecycle->fieldsChanged($parent->fresh(), array_keys($changes), $userId);
        });
        UsageEvent::record($addendum->company_id, $userId, 'CONTRACT_VALIDATED', ['contract_id' => $addendum->id, 'addendum_of' => $parent->id]);

        return $addendum->fresh();
    }
}
