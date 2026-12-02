<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\ContractEvent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'type' => ['nullable', Rule::in(ContractEvent::TYPES)],
            'status' => ['nullable', 'string'],
            'responsible_user_id' => ['nullable', 'integer'],
            'contract_id' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        $q = ContractEvent::query()
            ->whereHas('contract', function ($c) use ($user, $data) {
                $c->visibleTo($user)->where('relation', '!=', 'addendum');
                if (! empty($data['responsible_user_id'])) {
                    $c->where('responsible_user_id', $data['responsible_user_id']);
                }
            })
            ->with(['contract.property', 'contract.parties', 'contract.responsible'])
            ->orderBy('due_date')->orderBy('id');

        if (! empty($data['from'])) {
            $q->whereDate('due_date', '>=', $data['from']);
        }
        if (! empty($data['to'])) {
            $q->whereDate('due_date', '<=', $data['to']);
        }
        if (! empty($data['type'])) {
            $q->where('type', $data['type']);
        }
        if (! empty($data['status'])) {
            $q->whereIn('status', explode(',', $data['status']));
        }
        if (! empty($data['contract_id'])) {
            $q->where('contract_id', $data['contract_id']);
        }

        return response()->json(['data' => $q->limit(1000)->get()->map(fn ($e) => self::row($e))]);
    }

    public function update(Request $request, ContractEvent $event): JsonResponse
    {
        $this->authorize('update', $event->contract);
        $data = $request->validate([
            'status' => ['required', Rule::in(['pending', 'done', 'dismissed'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $event->update([
            'status' => $data['status'],
            'notes' => $data['notes'] ?? $event->notes,
            'done_by' => $data['status'] === 'pending' ? null : $request->user()->id,
            'done_at' => $data['status'] === 'pending' ? null : now(),
        ]);

        return response()->json(['data' => self::row($event->fresh(['contract.property', 'contract.parties', 'contract.responsible']))]);
    }

    public static function row(ContractEvent $e): array
    {
        /** @var Contract $c */
        $c = $e->contract;

        return [
            'id' => $e->id,
            'type' => $e->type,
            'due_date' => $e->due_date->toDateString(),
            'title' => $e->title,
            'status' => $e->status,
            'notes' => $e->notes,
            'details' => $e->details,
            'contract' => [
                'id' => $c->id,
                'label' => $c->label(),
                'status' => $c->status,
                'adjustment_type' => $c->adjustment_type,
                'responsible' => $c->responsible ? ['id' => $c->responsible->id, 'name' => $c->responsible->name] : null,
            ],
        ];
    }
}
