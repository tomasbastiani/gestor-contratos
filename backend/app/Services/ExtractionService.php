<?php

namespace App\Services;

use App\Models\Contract;
use App\Models\ContractDocument;
use App\Models\UsageEvent;
use App\Services\Extraction\ContractExtractor;
use App\Services\Extraction\ExtractionFailed;
use App\Services\Extraction\ExtractionInput;
use App\Services\Extraction\ExtractionOutput;
use App\Services\Extraction\ExtractorFactory;
use App\Services\Extraction\InvalidExtractionOutput;
use App\Support\FieldSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Orquesta la extracción: arma la entrada, llama al driver (con un reintento si
 * la salida es inválida), verifica las citas y guarda las aserciones sugeridas.
 */
class ExtractionService
{
    public function __construct(private ExtractorFactory $factory, private QuoteVerifier $verifier)
    {
    }

    /**
     * @return string estado del lote: ready | manual | error
     */
    public function run(Contract $contract, ?ContractExtractor $extractor = null): string
    {
        $contract->loadMissing('company');
        $extractor ??= $this->factory->for($contract->company);
        $doc = $contract->documents()->whereIn('kind', ['contract', 'addendum'])->latest('id')->first()
            ?? $contract->documents()->latest('id')->first();
        if (! $doc) {
            $contract->update(['extraction_error' => 'El contrato no tiene documentos para extraer.']);

            return 'error';
        }

        $pagesModels = $doc->pagesText()->get();
        $pages = [];
        foreach ($pagesModels as $p) {
            $pages[$p->page_number] = ['text' => (string) $p->text, 'needs_ocr' => $p->needs_ocr];
        }
        $scanned = ! $doc->has_text;
        $input = new ExtractionInput(
            array_map(fn ($p) => $p['text'], $pages),
            $scanned,
            $doc->hasFile() ? DocumentStore::disk()->path($doc->path) : null,
            $contract->relation,
        );

        $contract->fill([
            'schema_version' => config('contracts.schema_version'),
            'extractor_driver' => $extractor->name(),
            'extractor_version' => $extractor->version(),
            'extraction_error' => null,
            'extraction_warnings' => [],
        ]);

        if ($scanned && ! $extractor->supportsScanned()) {
            $contract->requires_manual_entry = true;
            $contract->extraction_warnings = ['Documento escaneado: requiere carga manual.'];
            $contract->save();

            return 'manual';
        }

        try {
            $output = $this->callWithRetry($extractor, $input);
        } catch (InvalidExtractionOutput $e) {
            $contract->extraction_error = 'La extracción automática devolvió datos inválidos dos veces. Cargá los datos a mano. ('.$e->getMessage().')';
            $contract->requires_manual_entry = true;
            $contract->save();

            return 'error';
        } catch (ExtractionFailed $e) {
            $contract->extraction_error = $e->getMessage();
            $contract->requires_manual_entry = true;
            $contract->save();

            return $scanned ? 'manual' : 'error';
        }

        DB::transaction(fn () => $this->storeAssertions($contract, $doc, $output, $pages));

        $contract->requires_manual_entry = false;
        $contract->ai_tokens_in = $output->tokensIn ?: null;
        $contract->ai_tokens_out = $output->tokensOut ?: null;
        $contract->extraction_warnings = $output->warnings;
        $avg = $contract->assertions()->where('source', '!=', 'user')->avg('confidence');
        $contract->overall_confidence = $avg !== null ? number_format((float) $avg, 3, '.', '') : null;
        $contract->save();

        UsageEvent::record($contract->company_id, null, 'CONTRACT_EXTRACTED', [
            'contract_id' => $contract->id,
            'driver' => $extractor->name(),
            'tokens_in' => $output->tokensIn,
            'tokens_out' => $output->tokensOut,
            'cost_usd' => $this->estimatedCost($output->tokensIn, $output->tokensOut),
        ]);
        // Solo métricas, sin datos personales.
        Log::info('Extracción completada', ['contract_id' => $contract->id, 'driver' => $extractor->name(), 'fields' => count($output->fields)]);

        return 'ready';
    }

    private function callWithRetry(ContractExtractor $extractor, ExtractionInput $input): ExtractionOutput
    {
        try {
            return $extractor->extract($input);
        } catch (InvalidExtractionOutput) {
            // Un reintento; si falla de nuevo, se propaga.
            return $extractor->extract($input);
        }
    }

    /** Costo estimado en USD (string decimal, sin float). */
    public function estimatedCost(int $in, int $out): string
    {
        $pin = \Brick\Math\BigDecimal::of((string) config('contracts.ai.price_input_per_mtok', '0'));
        $pout = \Brick\Math\BigDecimal::of((string) config('contracts.ai.price_output_per_mtok', '0'));

        return (string) $pin->multipliedBy($in)->plus($pout->multipliedBy($out))
            ->dividedBy(1000000, 6, \Brick\Math\RoundingMode::HALF_UP);
    }

    private function storeAssertions(Contract $contract, ContractDocument $doc, ExtractionOutput $out, array $pages): void
    {
        // Se descartan las sugerencias anteriores; se respetan los datos ya aceptados.
        $contract->assertions()->whereIn('status', ['suggested', 'rejected'])->where('source', '!=', 'user')->delete();
        $accepted = $contract->assertions()->whereIn('status', ['validated', 'corrected'])->pluck('field')->all();
        $source = $contract->extractor_driver === 'fake' ? 'rule' : 'ai';
        $currency = $out->fields['rent_currency']['value'] ?? $contract->rent_currency;

        foreach ($out->fields as $field => $item) {
            if (in_array($field, $accepted, true)) {
                continue;
            }
            $display = FieldSchema::display($field, $item['value'], $field === 'deposit_amount' ? ($out->fields['deposit_currency']['value'] ?? $currency) : $currency);
            $this->createAssertion($contract, $doc, $field, $item['value'], $display, $item, $pages, $source);
        }

        $acceptedParties = $contract->assertions()->where('field', 'like', 'parties[%')->whereIn('status', ['validated', 'corrected'])->get()
            ->map(fn ($a) => QuoteVerifier::normalize(($a->rawValue()['role'] ?? '').'|'.($a->rawValue()['full_name'] ?? '')))->all();
        $next = $contract->assertions()->where('field', 'like', 'parties[%')->count();
        foreach ($out->parties as $p) {
            $key = QuoteVerifier::normalize($p['role'].'|'.$p['full_name']);
            if (in_array($key, $acceptedParties, true)) {
                continue;
            }
            $value = array_intersect_key($p, array_flip(['role', 'full_name', 'kind', 'document_type', 'document_number']));
            $this->createAssertion($contract, $doc, 'parties['.$next++.']', $value, FieldSchema::display('parties', $value), $p, $pages, $source);
        }

        if ($out->property && ! in_array('property', $accepted, true)) {
            $value = array_intersect_key($out->property, array_flip(['address_line', 'unit', 'city', 'province']));
            $this->createAssertion($contract, $doc, 'property', $value, FieldSchema::display('property', $value), $out->property, $pages, $source);
        }
    }

    private function createAssertion(Contract $contract, ContractDocument $doc, string $field, mixed $value, ?string $display, array $item, array $pages, string $source): void
    {
        $check = $this->verifier->verify($item['quote'], $item['page'], $pages);
        $confidence = $item['confidence'];
        $verified = $check['status'] === QuoteVerifier::VERIFIED;
        if (! $verified && $item['quote'] !== null && $check['status'] === QuoteVerifier::NOT_FOUND) {
            $confidence = min($confidence, (float) config('contracts.unverified_quote_max_confidence', 0.4));
        }
        if ($item['quote'] === null) {
            $confidence = min($confidence, (float) config('contracts.unverified_quote_max_confidence', 0.4));
        }

        $contract->assertions()->create([
            'contract_document_id' => $doc->id,
            'field' => $field,
            'value' => ['v' => $value],
            'value_display' => $display,
            'page_number' => $check['page'],
            'quote' => $item['quote'],
            'quote_verified' => $verified,
            'confidence' => number_format($confidence, 3, '.', ''),
            'source' => $source,
            'status' => 'suggested',
        ]);
    }
}
