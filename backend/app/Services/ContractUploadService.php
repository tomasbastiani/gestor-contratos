<?php

namespace App\Services;

use App\Jobs\ProcessContractDocument;
use App\Models\Contract;
use App\Models\UploadBatch;
use App\Models\UsageEvent;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Subida de uno o varios PDFs: crea los contratos en borrador, el lote
 * y encola el procesamiento (texto por página + extracción).
 */
class ContractUploadService
{
    public function __construct(private DocumentStore $store)
    {
    }

    /**
     * @param  UploadedFile[]  $files
     */
    public function upload(User $user, array $files, string $relation = 'original', ?Contract $parent = null): UploadBatch
    {
        $batch = UploadBatch::create([
            'company_id' => $user->company_id,
            'user_id' => $user->id,
            'files_total' => count($files),
            'status' => 'processing',
            'items' => [],
        ]);

        $items = [];
        $toDispatch = [];
        foreach ($files as $i => $file) {
            $sha = hash_file('sha256', $file->getRealPath());
            $dup = $this->store->findDuplicate($user->company_id, $sha);
            if ($dup) {
                $items[] = [
                    'index' => $i,
                    'name' => $file->getClientOriginalName(),
                    'contract_id' => $dup->contract_id,
                    'state' => 'duplicate',
                    'message' => "Este documento ya está cargado en el contrato #{$dup->contract_id} ({$dup->contract->label()}).",
                ];

                continue;
            }

            [$contract, $doc] = DB::transaction(function () use ($user, $file, $relation, $parent, $batch) {
                $contract = Contract::create([
                    'company_id' => $user->company_id,
                    'status' => 'draft',
                    'relation' => $relation,
                    'parent_contract_id' => $parent?->id,
                    'contract_type' => $relation === 'original' ? null : $parent?->contract_type,
                    'responsible_user_id' => $parent?->responsible_user_id ?? $user->id,
                    'upload_batch_id' => $batch->id,
                    'property_id' => $relation === 'addendum' ? $parent?->property_id : null,
                ]);
                $contract->statusHistory()->create(['user_id' => $user->id, 'from_status' => null, 'to_status' => 'draft', 'comment' => 'PDF subido']);
                $doc = $this->store->store($contract, $file, $relation === 'addendum' ? 'addendum' : 'contract', $user);

                return [$contract, $doc];
            });

            UsageEvent::record($user->company_id, $user->id, 'CONTRACT_UPLOADED', ['contract_id' => $contract->id, 'size' => $doc->size]);
            $items[] = [
                'index' => $i,
                'name' => $file->getClientOriginalName(),
                'contract_id' => $contract->id,
                'state' => 'uploaded',
                'message' => null,
            ];
            $toDispatch[] = [$contract->id, $doc->id];
        }

        $dupCount = collect($items)->where('state', 'duplicate')->count();
        $batch->update([
            'items' => $items,
            'files_failed' => $dupCount,
            'status' => $dupCount === count($files) ? 'done_with_errors' : 'processing',
        ]);

        foreach ($toDispatch as [$contractId, $docId]) {
            ProcessContractDocument::dispatch($contractId, $docId, $batch->id);
        }

        return $batch->fresh();
    }

    /** Actualiza el estado de un archivo del lote. */
    public static function updateBatchItem(?int $batchId, int $contractId, string $state, ?string $message = null): void
    {
        if (! $batchId) {
            return;
        }
        DB::transaction(function () use ($batchId, $contractId, $state, $message) {
            $batch = UploadBatch::withoutGlobalScopes()->lockForUpdate()->find($batchId);
            if (! $batch) {
                return;
            }
            $items = $batch->items ?? [];
            foreach ($items as &$item) {
                if ((int) ($item['contract_id'] ?? 0) === $contractId && $item['state'] !== 'duplicate') {
                    $item['state'] = $state;
                    $item['message'] = $message;
                }
            }
            unset($item);
            $final = ['ready', 'manual', 'error'];
            $done = collect($items)->filter(fn ($i) => in_array($i['state'], $final, true))->count();
            $failed = collect($items)->filter(fn ($i) => in_array($i['state'], ['error', 'duplicate'], true))->count();
            $finished = collect($items)->every(fn ($i) => in_array($i['state'], array_merge($final, ['duplicate']), true));
            $batch->update([
                'items' => $items,
                'files_done' => $done,
                'files_failed' => $failed,
                'status' => $finished ? ($failed ? 'done_with_errors' : 'done') : 'processing',
            ]);
        });
    }
}
