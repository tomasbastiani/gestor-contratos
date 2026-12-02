<?php

namespace App\Http\Controllers;

use App\Models\CsvImport;
use App\Services\CsvImportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CsvImportController extends Controller
{
    public function __construct(private CsvImportService $service)
    {
    }

    public function index(): JsonResponse
    {
        return response()->json(['data' => CsvImport::query()->latest('id')->limit(50)->get()
            ->map(fn (CsvImport $i) => $this->payload($i, false))]);
    }

    public function template(): Response
    {
        return response($this->service->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="plantilla-contratos.csv"',
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ], ['file.mimes' => 'El archivo debe ser CSV (separado por ; o ,).']);
        $import = $this->service->preview($request->user(), $request->file('file'));

        return response()->json(['data' => $this->payload($import, true)], 201);
    }

    public function show(CsvImport $csvImport): JsonResponse
    {
        return response()->json(['data' => $this->payload($csvImport, true)]);
    }

    public function apply(Request $request, CsvImport $csvImport): JsonResponse
    {
        $import = $this->service->apply($csvImport, $request->user());

        return response()->json(['data' => $this->payload($import, false)]);
    }

    public function rollback(CsvImport $csvImport): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->service->rollback($csvImport), false)]);
    }

    private function payload(CsvImport $i, bool $withRows): array
    {
        return [
            'id' => $i->id,
            'original_name' => $i->original_name,
            'status' => $i->status,
            'rows_total' => $i->rows_total,
            'rows_ok' => $i->rows_ok,
            'rows_error' => $i->rows_error,
            'errors' => $i->errors ?? [],
            'created_contracts' => count($i->created_ids['contracts'] ?? []),
            'created_at' => $i->created_at?->toIso8601String(),
            'rows' => $withRows && $i->status === 'preview' ? $this->service->previewRows($i) : [],
        ];
    }
}
