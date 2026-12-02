<?php

namespace App\Services;

use App\Models\Assertion;
use App\Models\Contract;
use App\Models\Party;
use App\Models\Property;
use App\Models\RentHistory;
use App\Support\FieldSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aplica valores validados (por el usuario o por una aserción aceptada)
 * al contrato, a sus partes y a su inmueble.
 */
class ContractWriter
{
    /**
     * Carga directa de valores por el usuario: quedan como aserciones source=user ya validadas.
     *
     * @param  array  $fields  campos simples (field => valor)
     * @param  array|null  $parties  lista de partes [{role, full_name, document_type, document_number, kind}]
     * @param  array|null  $property  datos del inmueble o ['id' => ...]
     * @return array campos simples que cambiaron
     */
    public function applyUserValues(Contract $contract, array $fields, ?array $parties, ?array $property, ?int $userId): array
    {
        $errors = [];
        $normalized = [];
        foreach ($fields as $field => $value) {
            if (! FieldSchema::has($field)) {
                continue;
            }
            try {
                $normalized[$field] = FieldSchema::normalize($field, $value);
            } catch (\InvalidArgumentException $e) {
                $errors[$field] = $e->getMessage();
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return DB::transaction(function () use ($contract, $normalized, $parties, $property, $userId) {
            $changed = [];
            foreach ($normalized as $field => $value) {
                $old = $this->currentValue($contract, $field);
                if ($old !== $value) {
                    $changed[] = $field;
                }
                $this->upsertUserAssertion($contract, $field, $value, $userId);
                $contract->{$field} = $value;
            }
            $contract->save();

            if ($parties !== null) {
                $this->replaceParties($contract, $parties, $userId);
            }
            if ($property !== null) {
                $this->setProperty($contract, $property, $userId);
            }

            // Si cambió el monto inicial antes de activar, se refleja en el historial.
            if (in_array('rent_amount', $changed, true) || in_array('rent_currency', $changed, true)) {
                if ($contract->isLive() && $contract->rent_amount !== null) {
                    // Contrato vigente: el cambio directo queda como ajuste manual desde hoy.
                    RentHistory::create([
                        'contract_id' => $contract->id, 'amount' => $contract->rent_amount, 'currency' => $contract->rent_currency,
                        'valid_from' => now()->toDateString(), 'reason' => 'manual', 'notes' => 'Edición directa del monto', 'created_by' => $userId,
                    ]);
                } else {
                    $this->syncInitialRent($contract, $userId);
                }
            }

            return $changed;
        });
    }

    public function currentValue(Contract $contract, string $field): mixed
    {
        $v = $contract->{$field};
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }

        return $v;
    }

    private function upsertUserAssertion(Contract $contract, string $field, mixed $value, ?int $userId): void
    {
        $a = $contract->assertions()->where('field', $field)->latest('id')->first();
        $display = FieldSchema::display($field, $value, $field === 'deposit_amount' ? $contract->deposit_currency : $contract->rent_currency);
        if ($a) {
            $prev = $a->rawValue();
            $a->fill([
                'previous_value' => $prev !== $value ? ['v' => $prev] : $a->previous_value,
                'value' => ['v' => $value],
                'value_display' => $display,
                'status' => $a->source === 'user' || $prev === $value ? 'validated' : 'corrected',
                'validated_by' => $userId,
                'validated_at' => now(),
            ])->save();
        } else {
            $contract->assertions()->create([
                'field' => $field,
                'value' => ['v' => $value],
                'value_display' => $display,
                'source' => 'user',
                'status' => 'validated',
                'confidence' => 1,
                'quote_verified' => false,
                'validated_by' => $userId,
                'validated_at' => now(),
            ]);
        }
    }

    /** Reemplaza las partes del contrato por las indicadas. */
    public function replaceParties(Contract $contract, array $parties, ?int $userId): void
    {
        $contract->parties()->detach();
        $contract->assertions()->where('field', 'like', 'parties[%')->delete();
        foreach (array_values($parties) as $i => $p) {
            $party = $this->findOrCreateParty($contract->company_id, $p);
            $this->attachParty($contract, $party->id, $p['role'], $p['signer'] ?? true);
            $value = $this->partyValue($p, $party);
            $contract->assertions()->create([
                'field' => "parties[$i]",
                'value' => ['v' => $value],
                'value_display' => FieldSchema::display('parties', $value),
                'source' => 'user',
                'status' => 'validated',
                'confidence' => 1,
                'validated_by' => $userId,
                'validated_at' => now(),
            ]);
        }
        $contract->unsetRelation('parties');
    }

    /** Vincula una persona con un rol (la misma persona puede tener varios roles). */
    private function attachParty(Contract $contract, int $partyId, string $role, bool $signer): void
    {
        $exists = $contract->parties()->where('parties.id', $partyId)->wherePivot('role', $role)->exists();
        if (! $exists) {
            $contract->parties()->attach($partyId, ['role' => $role, 'signer' => $signer]);
        }
    }

    public function setProperty(Contract $contract, array $data, ?int $userId): void
    {
        if (! empty($data['id'])) {
            $prop = Property::findOrFail($data['id']);
        } else {
            $prop = $this->findOrCreateProperty($contract->company_id, $data, $contract->contract_type);
        }
        $contract->property_id = $prop->id;
        $contract->save();
        $value = $this->propertyValue($prop);
        $contract->assertions()->updateOrCreate(['field' => 'property'], [
            'value' => ['v' => $value],
            'value_display' => FieldSchema::display('property', $value),
            'source' => 'user',
            'status' => 'validated',
            'confidence' => 1,
            'validated_by' => $userId,
            'validated_at' => now(),
        ]);
        $contract->unsetRelation('property');
    }

    /** Aplica al contrato el valor de una aserción aceptada (validated/corrected). */
    public function applyAssertion(Assertion $a): void
    {
        $contract = $a->contract;
        $value = $a->rawValue();

        if (str_starts_with($a->field, 'parties[')) {
            if (! is_array($value) || empty($value['full_name']) || empty($value['role'])) {
                return;
            }
            $party = $this->findOrCreateParty($contract->company_id, $value);
            $this->attachParty($contract, $party->id, $value['role'], true);
            $contract->unsetRelation('parties');

            return;
        }
        if ($a->field === 'property') {
            if (is_array($value) && ! empty($value['address_line'])) {
                $prop = $this->findOrCreateProperty($contract->company_id, $value, $contract->contract_type);
                $contract->property_id = $prop->id;
                $contract->save();
                $contract->unsetRelation('property');
            }

            return;
        }
        if (FieldSchema::has($a->field)) {
            $contract->{$a->field} = $value;
            $contract->save();
            if (in_array($a->field, ['rent_amount', 'rent_currency'], true)) {
                $this->syncInitialRent($contract, $a->validated_by);
            }
        }
    }

    /** Quita del contrato el efecto de una aserción rechazada. */
    public function unapplyAssertion(Assertion $a): void
    {
        $contract = $a->contract;
        if (str_starts_with($a->field, 'parties[')) {
            $v = $a->rawValue();
            if (is_array($v) && ! empty($v['full_name'])) {
                $party = $this->matchParty($contract->company_id, $v);
                if ($party) {
                    $contract->parties()->wherePivot('role', $v['role'] ?? null)->detach($party->id);
                }
            }

            return;
        }
        if ($a->field === 'property') {
            $contract->property_id = null;
            $contract->save();

            return;
        }
        if (FieldSchema::has($a->field) && ! $contract->isLive()) {
            $contract->{$a->field} = null;
            $contract->save();
        }
    }

    /** Mantiene el registro "initial" del historial de montos mientras el contrato no está activo. */
    public function syncInitialRent(Contract $contract, ?int $userId): void
    {
        if ($contract->relation === 'addendum' || $contract->rent_amount === null || ! $contract->rent_currency) {
            return;
        }
        $hasAdjustments = $contract->rentHistory()->where('reason', '!=', 'initial')->exists();
        if ($hasAdjustments) {
            return;
        }
        RentHistory::updateOrCreate(
            ['contract_id' => $contract->id, 'reason' => 'initial'],
            [
                'amount' => $contract->rent_amount,
                'currency' => $contract->rent_currency,
                'valid_from' => $contract->start_date?->toDateString() ?? now()->toDateString(),
                'created_by' => $userId,
            ]
        );
    }

    public function findOrCreateParty(int $companyId, array $p): Party
    {
        $existing = $this->matchParty($companyId, $p);
        if ($existing) {
            return $existing;
        }

        return Party::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'kind' => $p['kind'] ?? (($p['document_type'] ?? null) === 'CUIT' && preg_match('/^3/', (string) ($p['document_number'] ?? '')) ? 'company' : 'person'),
            'full_name' => mb_substr(trim($p['full_name']), 0, 255),
            'document_type' => ! empty($p['document_number']) ? ($p['document_type'] ?? 'otro') : null,
            'document_number' => ! empty($p['document_number']) ? self::normalizeDocument($p['document_number']) : null,
            'email' => $p['email'] ?? null,
            'phone' => $p['phone'] ?? null,
            'address' => $p['address'] ?? null,
        ]);
    }

    public function matchParty(int $companyId, array $p): ?Party
    {
        $q = Party::withoutGlobalScopes()->where('company_id', $companyId);
        if (! empty($p['document_number'])) {
            return (clone $q)->where('document_number', self::normalizeDocument($p['document_number']))
                ->when(! empty($p['document_type']), fn ($w) => $w->where('document_type', $p['document_type']))
                ->first();
        }

        return $q->whereNull('document_number')->where('full_name', trim($p['full_name']))->first();
    }

    public function findOrCreateProperty(int $companyId, array $data, ?string $contractType): Property
    {
        $address = trim($data['address_line']);
        $unit = isset($data['unit']) && $data['unit'] !== '' ? trim($data['unit']) : null;
        $existing = Property::withoutGlobalScopes()->where('company_id', $companyId)
            ->where('address_line', $address)
            ->where(fn ($q) => $unit === null ? $q->whereNull('unit') : $q->where('unit', $unit))
            ->first();
        if ($existing) {
            return $existing;
        }
        $type = $data['type'] ?? match ($contractType) {
            'comercial' => 'comercial', 'cochera' => 'cochera', 'vivienda' => 'vivienda', default => 'otro',
        };

        return Property::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'type' => in_array($type, Property::TYPES, true) ? $type : 'otro',
            'address_line' => mb_substr($address, 0, 255),
            'unit' => $unit,
            'city' => $data['city'] ?? null,
            'province' => $data['province'] ?? null,
            'postal_code' => $data['postal_code'] ?? null,
        ]);
    }

    /** Documentos sin puntos ni guiones (los CUIT se guardan con guiones). */
    public static function normalizeDocument(string $doc): string
    {
        $digits = preg_replace('/\D/', '', $doc);
        if (strlen($digits) === 11) {
            return substr($digits, 0, 2).'-'.substr($digits, 2, 8).'-'.substr($digits, 10);
        }

        return $digits !== '' ? $digits : trim($doc);
    }

    private function partyValue(array $p, Party $party): array
    {
        return [
            'role' => $p['role'],
            'full_name' => $party->full_name,
            'document_type' => $party->document_type,
            'document_number' => $party->document_number,
            'kind' => $party->kind,
            'party_id' => $party->id,
        ];
    }

    private function propertyValue(Property $p): array
    {
        return [
            'id' => $p->id,
            'address_line' => $p->address_line,
            'unit' => $p->unit,
            'city' => $p->city,
            'province' => $p->province,
            'type' => $p->type,
        ];
    }
}
