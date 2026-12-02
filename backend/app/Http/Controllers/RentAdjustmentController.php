<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Services\ContractPresenter;
use App\Services\RenewalService;
use App\Services\RentAdjustmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class RentAdjustmentController extends Controller
{
    public function __construct(private RentAdjustmentService $service)
    {
    }

    private function rules(): array
    {
        return [
            'method' => ['nullable', Rule::in(['fixed_pct', 'index', 'amount'])],
            'pct' => ['nullable', 'string', 'max:20'],
            'index_from' => ['nullable', 'string', 'max:30'],
            'index_to' => ['nullable', 'string', 'max:30'],
            'amount' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function preview(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize('view', $contract);
        $data = $request->validate($this->rules());
        $next = $this->service->nextPendingEvent($contract);

        return response()->json(['data' => array_merge($this->service->preview($contract, $data), [
            'adjustment_type' => $contract->adjustment_type,
            'adjustment_index' => $contract->adjustment_index,
            'adjustment_pct' => $contract->adjustment_pct,
            'next_event' => $next ? ['id' => $next->id, 'due_date' => $next->due_date->toDateString(), 'title' => $next->title] : null,
        ])]);
    }

    public function store(Request $request, Contract $contract, ContractPresenter $presenter): JsonResponse
    {
        $this->authorize('update', $contract);
        $data = $request->validate($this->rules() + [
            'valid_from' => ['nullable', 'date'],
            'contract_event_id' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $this->service->record($contract, $data, $request->user()->id);

        return response()->json(['data' => $presenter->detail($contract->fresh())], 201);
    }

    public function renew(Request $request, Contract $contract, RenewalService $renewals, ContractPresenter $presenter): JsonResponse
    {
        $this->authorize('update', $contract);
        $renewal = $renewals->renew($contract, $request->user()->id);

        return response()->json(['data' => $presenter->detail($renewal)], 201);
    }
}
