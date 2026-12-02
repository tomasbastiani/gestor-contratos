<?php

namespace App\Services;

use App\Models\Contract;

/**
 * Reacciones a cambios del contrato (activación, cambios de campos validados).
 * La generación de eventos se agrega en la etapa 5.
 */
class ContractLifecycle
{
    public function contractActivated(Contract $contract): void
    {
    }

    /** @param  string[]  $fields */
    public function fieldsChanged(Contract $contract, array $fields, ?int $userId = null): void
    {
    }
}
