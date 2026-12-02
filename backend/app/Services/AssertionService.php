<?php

namespace App\Services;

use App\Models\Assertion;
use App\Models\Contract;
use App\Models\Party;
use App\Support\FieldSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Validación de aserciones por una persona: validar, corregir o rechazar.
 * Solo los valores aceptados se aplican al contrato.
 */
class AssertionService
{
    public function __construct(private ContractWriter $writer, private ContractLifecycle $lifecycle)
    {
    }

    public function review(Assertion $a, string $status, bool $hasValue, mixed $value, int $userId): Assertion
    {
        $contract = $a->contract;
        if ($contract->status === 'extracting') {
            throw ValidationException::withMessages(['status' => 'El contrato se está procesando.']);
        }

        return DB::transaction(function () use ($a, $status, $hasValue, $value, $userId, $contract) {
            $old = $a->rawValue();
            if ($status === 'corrected') {
                if (! $hasValue) {
                    throw ValidationException::withMessages(['value' => 'Indicá el valor corregido (o vacío si no figura en el contrato).']);
                }
                $new = $this->normalizeValue($a->field, $value);
                $currency = $a->field === 'deposit_amount' ? $contract->deposit_currency : $contract->rent_currency;
                $a->fill([
                    'previous_value' => ['v' => $old],
                    'value' => ['v' => $new],
                    'value_display' => FieldSchema::display($a->field, $new, $currency),
                ]);
            }
            if ($status === 'rejected' && $a->isAccepted()) {
                $this->writer->unapplyAssertion($a);
            }
            $a->status = $status;
            $a->validated_by = $userId;
            $a->validated_at = now();
            $a->save();

            if ($a->isAccepted()) {
                $before = FieldSchema::has($a->field) ? $this->writer->currentValue($contract, $a->field) : null;
                $this->writer->applyAssertion($a);
                $contract->refresh();
                if (FieldSchema::has($a->field) && $before !== $this->writer->currentValue($contract, $a->field)) {
                    $this->lifecycle->fieldsChanged($contract, [$a->field], $userId);
                }
            } elseif ($status === 'rejected' && FieldSchema::has($a->field)) {
                $this->lifecycle->fieldsChanged($contract->refresh(), [$a->field], $userId);
            }

            return $a->fresh();
        });
    }

    /** Valida en bloque las sugerencias con cita verificada y confianza alta. */
    public function validateAll(Contract $contract, int $userId): int
    {
        $threshold = $contract->company->validateAllThreshold();
        $count = 0;
        $items = $contract->assertions()->where('status', 'suggested')->where('quote_verified', true)
            ->orderBy('id')->get()
            ->filter(fn (Assertion $a) => (float) $a->confidence >= $threshold);
        foreach ($items as $a) {
            $this->review($a, 'validated', false, null, $userId);
            $count++;
        }

        return $count;
    }

    private function normalizeValue(string $field, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (str_starts_with($field, 'parties[')) {
            if (! is_array($value) || empty($value['full_name']) || ! in_array($value['role'] ?? null, Contract::PARTY_ROLES, true)) {
                throw ValidationException::withMessages(['value' => 'La parte necesita nombre y rol.']);
            }
            $docType = $value['document_type'] ?? null;

            return [
                'role' => $value['role'],
                'full_name' => mb_substr(trim($value['full_name']), 0, 255),
                'kind' => in_array($value['kind'] ?? null, ['person', 'company'], true) ? $value['kind'] : 'person',
                'document_type' => ! empty($value['document_number']) ? (in_array($docType, Party::DOCUMENT_TYPES, true) ? $docType : 'otro') : null,
                'document_number' => ! empty($value['document_number']) ? ContractWriter::normalizeDocument((string) $value['document_number']) : null,
            ];
        }
        if ($field === 'property') {
            if (! is_array($value) || empty($value['address_line'])) {
                throw ValidationException::withMessages(['value' => 'El inmueble necesita una dirección.']);
            }

            return [
                'address_line' => mb_substr(trim($value['address_line']), 0, 255),
                'unit' => ! empty($value['unit']) ? mb_substr(trim($value['unit']), 0, 50) : null,
                'city' => ! empty($value['city']) ? mb_substr(trim($value['city']), 0, 120) : null,
                'province' => ! empty($value['province']) ? mb_substr(trim($value['province']), 0, 120) : null,
            ];
        }
        try {
            return FieldSchema::normalize($field, $value);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['value' => $e->getMessage()]);
        }
    }
}
