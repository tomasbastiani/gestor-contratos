<?php

namespace App\Services\Extraction;

use App\Models\Company;

/**
 * Elige el driver: anthropic solo si la empresa activó la IA y hay API key y modelo
 * configurados; si no, fake (ningún dato sale de la máquina).
 */
class ExtractorFactory
{
    public function for(Company $company): ContractExtractor
    {
        if ($this->aiAvailable() && $company->ai_enabled && config('contracts.ai.driver') === 'anthropic') {
            return new AnthropicExtractor(config('contracts.ai.anthropic'));
        }

        return new FakeExtractor();
    }

    public function aiAvailable(): bool
    {
        return filled(config('contracts.ai.anthropic.api_key')) && filled(config('contracts.ai.anthropic.model'));
    }
}
