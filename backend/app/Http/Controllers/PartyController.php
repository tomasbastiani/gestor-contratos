<?php

namespace App\Http\Controllers;

use App\Http\Requests\PartyRequest;
use App\Models\Contract;
use App\Models\Party;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PartyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Party::query()->withCount('contracts')->orderBy('full_name');
        if ($term = trim((string) $request->query('q'))) {
            $digits = preg_replace('/\D/', '', $term);
            $q->where(function ($w) use ($term, $digits) {
                $w->where('full_name', 'like', "%$term%")
                    ->orWhere('document_number', 'like', "%$term%");
                if ($digits !== '' && $digits !== $term) {
                    $w->orWhere('document_number', 'like', "%$digits%");
                }
            });
        }

        return response()->json($q->paginate($this->perPage($request)));
    }

    public function store(PartyRequest $request): JsonResponse
    {
        $party = Party::create($request->validated());

        return response()->json(['data' => $party], 201);
    }

    public function show(Party $party): JsonResponse
    {
        $this->authorize('view', $party);

        return response()->json(['data' => $party]);
    }

    public function update(PartyRequest $request, Party $party): JsonResponse
    {
        $this->authorize('update', $party);
        $party->update($request->validated());

        return response()->json(['data' => $party]);
    }

    public function destroy(Party $party): JsonResponse
    {
        $this->authorize('delete', $party);
        if ($party->contracts()->exists()) {
            return response()->json(['message' => 'No se puede eliminar: la persona figura en contratos.'], 422);
        }
        $party->delete();

        return response()->json(['message' => 'Persona eliminada.']);
    }

    public function contracts(Request $request, Party $party): JsonResponse
    {
        $this->authorize('view', $party);
        $contracts = Contract::query()->visibleTo($request->user())
            ->whereHas('parties', fn ($q) => $q->where('parties.id', $party->id))
            ->with(['property', 'parties'])
            ->orderByDesc('start_date')
            ->get();

        return response()->json(['data' => $contracts->map(fn (Contract $c) => [
            'id' => $c->id,
            'label' => $c->label(),
            'status' => $c->status,
            'role' => $c->parties->firstWhere('id', $party->id)?->pivot->role,
            'start_date' => $c->start_date?->toDateString(),
            'end_date' => $c->end_date?->toDateString(),
        ])]);
    }
}
