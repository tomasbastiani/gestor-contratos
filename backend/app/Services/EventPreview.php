<?php

namespace App\Services;

use App\Models\Contract;

/**
 * Eventos que se generarían al activar un contrato, calculados con sus datos validados.
 */
class EventPreview
{
    public function __construct(private EventGenerator $generator)
    {
    }

    public function forContract(Contract $contract): array
    {
        if ($contract->relation === 'addendum') {
            return [];
        }

        return $this->generator->compute($contract);
    }
}
