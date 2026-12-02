<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractNote;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContractNoteController extends Controller
{
    public function index(Contract $contract): JsonResponse
    {
        $this->authorize('view', $contract);

        return response()->json(['data' => $contract->notes()->with('user:id,name')->get()]);
    }

    public function store(Request $request, Contract $contract): JsonResponse
    {
        $this->authorize('update', $contract);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $note = $contract->notes()->create(['user_id' => $request->user()->id, 'body' => $data['body']]);

        return response()->json(['data' => $note->load('user:id,name')], 201);
    }

    public function show(Contract $contract, ContractNote $note): JsonResponse
    {
        $this->authorize('view', $contract);
        abort_unless((int) $note->contract_id === (int) $contract->id, 404);

        return response()->json(['data' => $note->load('user:id,name')]);
    }

    public function update(Request $request, Contract $contract, ContractNote $note): JsonResponse
    {
        $this->authorize('update', $contract);
        abort_unless((int) $note->contract_id === (int) $contract->id, 404);
        abort_unless((int) $note->user_id === (int) $request->user()->id || $request->user()->isOwner(), 403);
        $data = $request->validate(['body' => ['required', 'string', 'max:5000']]);
        $note->update($data);

        return response()->json(['data' => $note->load('user:id,name')]);
    }

    public function destroy(Request $request, Contract $contract, ContractNote $note): JsonResponse
    {
        $this->authorize('update', $contract);
        abort_unless((int) $note->contract_id === (int) $contract->id, 404);
        abort_unless((int) $note->user_id === (int) $request->user()->id || $request->user()->isOwner(), 403);
        $note->delete();

        return response()->json(['message' => 'Nota eliminada.']);
    }
}
