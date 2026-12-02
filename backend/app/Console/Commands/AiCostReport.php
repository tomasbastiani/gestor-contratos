<?php

namespace App\Console\Commands;

use App\Models\UsageEvent;
use App\Services\ExtractionService;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Console\Command;

/**
 * Costo de IA medido por contrato (a partir de los tokens registrados en cada extracción).
 */
class AiCostReport extends Command
{
    protected $signature = 'contracts:ai-cost';

    protected $description = 'Muestra el costo de IA medido por contrato (tokens y USD)';

    public function handle(ExtractionService $extraction): int
    {
        $events = UsageEvent::withoutGlobalScopes()->where('type', 'CONTRACT_EXTRACTED')->get()
            ->filter(fn ($e) => ($e->payload['driver'] ?? null) === 'anthropic');
        if ($events->isEmpty()) {
            $this->warn('Todavía no hay extracciones con el driver anthropic. Activá la IA en una empresa y subí contratos.');

            return self::SUCCESS;
        }
        $in = (int) $events->sum(fn ($e) => $e->payload['tokens_in'] ?? 0);
        $out = (int) $events->sum(fn ($e) => $e->payload['tokens_out'] ?? 0);
        $n = $events->count();
        $total = BigDecimal::of($extraction->estimatedCost($in, $out));
        $this->table(['Extracciones', 'Tokens entrada (prom.)', 'Tokens salida (prom.)', 'USD total', 'USD por contrato'], [[
            $n,
            intdiv($in, $n),
            intdiv($out, $n),
            (string) $total->toScale(4, RoundingMode::HALF_UP),
            (string) $total->dividedBy($n, 4, RoundingMode::HALF_UP),
        ]]);
        $this->line('Precios usados (USD por millón de tokens): entrada '.config('contracts.ai.price_input_per_mtok').', salida '.config('contracts.ai.price_output_per_mtok').'.');

        return self::SUCCESS;
    }
}
