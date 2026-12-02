<?php

namespace App\Http\Controllers;

use App\Http\Requests\ContractDataRequest;
use App\Http\Requests\ContractUploadRequest;
use App\Models\Contract;
use App\Models\UploadBatch;
use App\Services\ContractLifecycle;
use App\Services\ContractPresenter;
use App\Services\ContractUploadService;
use App\Services\ContractWriter;
use App\Services\SearchService;
use App\Support\FieldSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ContractController extends Controller
{
    public function __construct(private ContractPresenter $presenter, private ContractWriter $writer)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'ends_from' => ['nullable', 'date'],
            'ends_to' => ['nullable', 'date'],
            'sort' => ['nullable', 'in:end_date,-end_date,start_date,-start_date,created_at,-created_at,rent_amount,-rent_amount'],
        ]);
        $q = Contract::query()->visibleTo($request->user())
            ->with(['property', 'parties', 'responsible', 'events' => fn ($e) => $e->where('type', 'adjustment_due')->where('status', 'pending')]);

        if ($s = $request->query('status')) {
            $q->whereIn('status', explode(',', $s));
        }
        if ($request->filled('relation')) {
            $q->where('relation', $request->query('relation'));
        }
        foreach (['contract_type', 'responsible_user_id', 'adjustment_index'] as $f) {
            if ($request->filled($f)) {
                $q->where($f, $request->query($f));
            }
        }
        if ($request->filled('currency')) {
            $q->where('rent_currency', $request->query('currency'));
        }
        if ($request->filled('ends_from')) {
            $q->whereDate('end_date', '>=', $request->query('ends_from'));
        }
        if ($request->filled('ends_to')) {
            $q->whereDate('end_date', '<=', $request->query('ends_to'));
        }
        if ($term = trim((string) $request->query('q'))) {
            $ids = app(SearchService::class)->contractIds($request->user(), $term);
            $q->whereIn('id', $ids ?: [0]);
        }

        $sort = $request->query('sort', 'end_date');
        $dir = str_starts_with($sort, '-') ? 'desc' : 'asc';
        $col = ltrim($sort, '-');
        // Los contratos sin fecha (borradores) van al final.
        $q->orderByRaw("CASE WHEN $col IS NULL THEN 1 ELSE 0 END")->orderBy($col, $dir)->orderBy('id');

        $page = $q->paginate($this->perPage($request));
        $page->getCollection()->transform(fn ($c) => $this->presenter->row($c));

        return response()->json($page);
    }

    public function schema(): JsonResponse
    {
        return response()->json([
            'groups' => FieldSchema::GROUPS,
            'fields' => FieldSchema::fields(),
            'party_roles' => Contract::PARTY_ROLES,
            'statuses' => Contract::STATUSES,
        ]);
    }

    /** Alta manual (sin PDF): los valores quedan como source=user, validados. */
    public function store(ContractDataRequest $request): JsonResponse
    {
        $user = $request->user();
        $contract = DB::transaction(function () use ($request, $user) {
            $contract = Contract::create([
                'company_id' => $user->company_id,
                'status' => 'draft',
                'relation' => 'original',
                'responsible_user_id' => $request->input('responsible_user_id', $user->id),
                'extractor_driver' => 'manual',
            ]);
            $contract->statusHistory()->create(['user_id' => $user->id, 'from_status' => null, 'to_status' => 'draft', 'comment' => 'Alta manual']);
            $this->writer->applyUserValues(
                $contract,
                $request->input('fields', []),
                $request->has('parties') ? $request->input('parties', []) : null,
                $request->input('property'),
                $user->id
            );
            $contract->setStatus('to_validate', $user->id);

            return $contract;
        });

        return response()->json(['data' => $this->presenter->detail($contract->fresh())], 201);
    }

    public function show(Contract $contract): JsonResponse
    {
        $this->authorize('view', $contract);

        return response()->json(['data' => $this->presenter->detail($contract)]);
    }

    /** Edición directa de campos: queda source=user, validado. */
    public function update(ContractDataRequest $request, Contract $contract): JsonResponse
    {
        $this->authorize('update', $contract);
        if (in_array($contract->status, ['extracting'], true)) {
            return response()->json(['message' => 'El contrato se está procesando. Esperá a que termine la extracción.'], 409);
        }
        if ($request->has('responsible_user_id')) {
            $contract->responsible_user_id = $request->input('responsible_user_id');
            $contract->save();
        }
        $changed = $this->writer->applyUserValues(
            $contract,
            $request->input('fields', []),
            $request->has('parties') ? $request->input('parties', []) : null,
            $request->input('property'),
            $request->user()->id
        );
        $this->afterFieldsChanged($contract, $changed);

        return response()->json(['data' => $this->presenter->detail($contract->fresh())]);
    }

    /** Regenera eventos cuando cambian campos validados relevantes. */
    protected function afterFieldsChanged(Contract $contract, array $changed): void
    {
        app(ContractLifecycle::class)->fieldsChanged($contract->fresh(), $changed, auth()->id());
    }

    public function destroy(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize('delete', $contract);
        if ($contract->isLive()) {
            return response()->json(['message' => 'No se puede eliminar un contrato activo. Registrá la rescisión.'], 422);
        }
        foreach ($contract->documents as $doc) {
            app(\App\Services\DocumentStore::class)->deleteFile($doc);
        }
        $contract->delete();

        return response()->json(['message' => 'Contrato eliminado.']);
    }

    public function upload(ContractUploadRequest $request, ContractUploadService $uploads): JsonResponse
    {
        $parent = $request->filled('parent_contract_id') ? Contract::findOrFail($request->input('parent_contract_id')) : null;
        if ($parent) {
            $this->authorize('update', $parent);
        }
        $batch = $uploads->upload($request->user(), $request->file('files'), $request->input('relation', 'original'), $parent);

        return response()->json(['data' => $this->batchPayload($batch)], 201);
    }

    public function batch(UploadBatch $batch): JsonResponse
    {
        return response()->json(['data' => $this->batchPayload($batch)]);
    }

    private function batchPayload(UploadBatch $b): array
    {
        return [
            'id' => $b->id,
            'files_total' => $b->files_total,
            'files_done' => $b->files_done,
            'files_failed' => $b->files_failed,
            'status' => $b->status,
            'items' => $b->items ?? [],
        ];
    }

    public function terminate(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize('update', $contract);
        $data = $request->validate([
            'date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);
        if (! $contract->isLive() && $contract->status !== 'expired') {
            return response()->json(['message' => 'Solo se pueden rescindir contratos activos o vencidos.'], 422);
        }
        DB::transaction(function () use ($contract, $data, $request) {
            $contract->terminated_at = $data['date'];
            $contract->termination_reason = $data['reason'];
            $contract->save();
            $contract->setStatus('terminated', $request->user()->id, 'Rescisión registrada');
            // Los eventos pendientes futuros ya no aplican.
            $contract->events()->where('status', 'pending')->where('type', '!=', 'deposit_return')
                ->update(['status' => 'dismissed', 'notes' => 'Contrato rescindido']);
            // El depósito se devuelve al desocupar: se mueve a la fecha de rescisión.
            $contract->events()->where('status', 'pending')->where('type', 'deposit_return')->update(['due_date' => $data['date']]);
        });

        return response()->json(['data' => $this->presenter->detail($contract->fresh())]);
    }
}
