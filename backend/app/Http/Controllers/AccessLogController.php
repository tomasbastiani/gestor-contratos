<?php

namespace App\Http\Controllers;

use App\Models\AccessLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Registro de accesos a documentos (solo owner). */
class AccessLogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = AccessLog::query()->with(['user:id,name', 'contract' => fn ($c) => $c->with(['property', 'parties'])])->latest('id');
        if ($request->filled('contract_id')) {
            $q->where('contract_id', $request->integer('contract_id'));
        }
        if ($request->filled('user_id')) {
            $q->where('user_id', $request->integer('user_id'));
        }
        $page = $q->paginate($this->perPage($request, 50));
        $page->getCollection()->transform(fn (AccessLog $l) => [
            'id' => $l->id,
            'action' => $l->action,
            'user' => $l->user?->name,
            'contract_id' => $l->contract_id,
            'contract_label' => $l->contract?->label(),
            'document_id' => $l->contract_document_id,
            'created_at' => $l->created_at?->toIso8601String(),
        ]);

        return response()->json($page);
    }
}
