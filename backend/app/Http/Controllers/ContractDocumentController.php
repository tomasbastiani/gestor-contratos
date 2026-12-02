<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractDocument;
use App\Services\ContractPresenter;
use App\Services\DocumentStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContractDocumentController extends Controller
{
    public function __construct(private DocumentStore $store)
    {
    }

    /** Vista (inline) o descarga autorizada. Cada acceso queda registrado. */
    public function show(Request $request, Contract $contract, ContractDocument $document): BinaryFileResponse|JsonResponse
    {
        $this->authorize('view', $contract);
        abort_unless((int) $document->contract_id === (int) $contract->id, 404);
        if (! $document->hasFile()) {
            return response()->json(['message' => 'El PDF original fue eliminado. Se conservan los datos validados.'], 410);
        }
        $download = $request->boolean('download');
        DocumentStore::logAccess($request->user(), $contract, $document, $download ? 'download_document' : 'view_document', $request->ip());

        $path = $this->store->absolutePath($document);
        $name = preg_replace('/[^\w.\- ]+/u', '_', $document->original_name) ?: 'contrato.pdf';
        $headers = [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        return $download
            ? response()->download($path, $name, $headers)
            : response()->file($path, $headers + ['Content-Disposition' => 'inline; filename="'.$name.'"']);
    }

    /** Adjunta un PDF a un contrato existente (por ejemplo, cargado por CSV o a mano). */
    public function store(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize('update', $contract);
        $max = (int) config('contracts.upload_max_kb');
        $data = $request->validate([
            'file' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', "max:$max"],
            'kind' => ['nullable', Rule::in(['contract', 'addendum', 'insurance', 'other'])],
        ], ['file.mimes' => 'Solo se aceptan archivos PDF.', 'file.mimetypes' => 'Solo se aceptan archivos PDF.']);

        $sha = hash_file('sha256', $request->file('file')->getRealPath());
        if ($dup = $this->store->findDuplicate($contract->company_id, $sha)) {
            return response()->json(['message' => "Este documento ya está cargado en el contrato #{$dup->contract_id}."], 422);
        }
        $doc = $this->store->store($contract, $request->file('file'), $data['kind'] ?? 'contract', $request->user());
        $this->store->extractText($doc);

        return response()->json(['data' => app(ContractPresenter::class)->detail($contract->fresh())], 201);
    }

    /** El owner elimina el PDF original y se conservan los datos validados. */
    public function destroy(Request $request, Contract $contract, ContractDocument $document): JsonResponse
    {
        $this->authorize('deleteDocument', $contract);
        abort_unless((int) $document->contract_id === (int) $contract->id, 404);
        $this->store->deleteFile($document);

        return response()->json(['message' => 'PDF eliminado. Los datos validados se conservan.']);
    }

    /** Texto de las páginas (para la cita y el visor sin PDF). */
    public function pages(Contract $contract, ContractDocument $document): JsonResponse
    {
        $this->authorize('view', $contract);
        abort_unless((int) $document->contract_id === (int) $contract->id, 404);

        return response()->json(['data' => $document->pagesText()->get(['page_number', 'text', 'needs_ocr'])]);
    }
}
