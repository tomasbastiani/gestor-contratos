<?php

namespace App\Services;

use App\Models\Contract;

/**
 * Eventos que se generarían al activar un contrato (se completa en la etapa 5).
 */
class EventPreview
{
    public function forContract(Contract $contract): array
    {
        return [];
    }
}
