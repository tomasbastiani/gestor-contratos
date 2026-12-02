<?php

namespace App\Jobs;

use App\Models\Contract;
use App\Models\ContractDocument;
use App\Services\ContractUploadService;
use App\Services\DocumentStore;
use App\Services\ExtractionService;
use App\Support\CompanyContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Procesa un PDF subido: extrae el texto por página y deja el contrato listo para validar.
 */
class ProcessContractDocument implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 300;

    public int $tries = 1;

    public function __construct(public int $contractId, public int $documentId, public ?int $batchId = null, public bool $reextract = false)
    {
    }

    public function handle(DocumentStore $store, ExtractionService $extraction): void
    {
        $contract = Contract::withoutGlobalScopes()->find($this->contractId);
        $doc = ContractDocument::find($this->documentId);
        if (! $contract || ! $doc) {
            return;
        }

        ContractUploadService::updateBatchItem($this->batchId, $contract->id, 'extracting');
        $contract->setStatus('extracting', null, 'Extracción de texto');

        $result = $store->extractText($doc);
        if ($result['error']) {
            $contract->extraction_error = $result['error'];
            $contract->requires_manual_entry = true;
            $contract->save();
            $contract->setStatus('to_validate', null, 'No se pudo leer el PDF');
            ContractUploadService::updateBatchItem($this->batchId, $contract->id, 'error', $result['error']);

            return;
        }

        $state = CompanyContext::run($contract->company_id, fn () => $extraction->run($contract->fresh()));
        $contract->refresh();
        $comment = match ($state) {
            'ready' => 'Datos extraídos: listos para validar',
            'manual' => 'Documento escaneado: requiere carga manual',
            default => 'Error en la extracción: cargar a mano',
        };
        $contract->setStatus('to_validate', null, $comment);
        ContractUploadService::updateBatchItem($this->batchId, $contract->id, $state, $state === 'ready' ? null : ($contract->extraction_error ?: $comment));
    }

    public function failed(\Throwable $e): void
    {
        $contract = Contract::withoutGlobalScopes()->find($this->contractId);
        if ($contract) {
            $contract->extraction_error = 'Error al procesar el documento.';
            $contract->save();
            if (in_array($contract->status, ['draft', 'extracting'], true)) {
                $contract->setStatus('to_validate', null, 'Error al procesar');
            }
        }
        ContractUploadService::updateBatchItem($this->batchId, $this->contractId, 'error', 'Error al procesar el documento.');
    }
}
