<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessContractDocument;
use App\Models\Assertion;
use App\Models\Contract;
use App\Services\AssertionService;
use App\Services\ContractActivator;
use App\Services\ContractPresenter;
use App\Services\EventPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ValidationController extends Controller
{
    public function __construct(private ContractPresenter $presenter)
    {
    }

    public function review(Request $request, Assertion $assertion, AssertionService $service): JsonResponse
    {
        $contract = $assertion->contract;
        abort_if(! $contract, 404);
        $this->authorize('update', $contract);
        $data = $request->validate([
            'status' => ['required', Rule::in(['validated', 'corrected', 'rejected'])],
            'value' => ['nullable'],
        ]);
        $updated = $service->review($assertion, $data['status'], $request->has('value'), $request->input('value'), $request->user()->id);

        return response()->json([
            'data' => $this->presenter->assertion($updated),
            'contract' => $this->presenter->detail($contract->fresh()),
        ]);
    }

    public function validateAll(Request $request, Contract $contract, AssertionService $service): JsonResponse
    {
        $this->authorize('update', $contract);
        $count = $service->validateAll($contract, $request->user()->id);

        return response()->json([
            'validated' => $count,
            'data' => $this->presenter->detail($contract->fresh()),
        ]);
    }

    public function activate(Request $request, Contract $contract, ContractActivator $activator): JsonResponse
    {
        $this->authorize('update', $contract);
        $activator->activate($contract, $request->user()->id);

        return response()->json(['data' => $this->presenter->detail($contract->fresh())]);
    }

    /** Eventos que se generarían al activar (sin guardarlos). */
    public function activationPreview(Contract $contract, EventPreview $preview): JsonResponse
    {
        $this->authorize('view', $contract);

        return response()->json(['data' => $preview->forContract($contract)]);
    }

    public function extract(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize('update', $contract);
        if (! in_array($contract->status, ['draft', 'to_validate'], true)) {
            return response()->json(['message' => 'Solo se puede reintentar la extracción en contratos pendientes de validación.'], 422);
        }
        $doc = $contract->documents()->whereIn('kind', ['contract', 'addendum'])->latest('id')->first();
        if (! $doc) {
            return response()->json(['message' => 'El contrato no tiene un PDF para extraer.'], 422);
        }
        ProcessContractDocument::dispatch($contract->id, $doc->id, null, true);

        return response()->json(['data' => $this->presenter->detail($contract->fresh())], 202);
    }
}
