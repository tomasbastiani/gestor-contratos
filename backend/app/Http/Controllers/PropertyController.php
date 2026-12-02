<?php

namespace App\Http\Controllers;

use App\Http\Requests\PropertyRequest;
use App\Models\Property;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PropertyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = Property::query()->withCount('contracts')->orderBy('address_line');
        if ($term = trim((string) $request->query('q'))) {
            $q->where(function ($w) use ($term) {
                $w->where('address_line', 'like', "%$term%")
                    ->orWhere('city', 'like', "%$term%")
                    ->orWhere('unit', 'like', "%$term%");
            });
        }
        if ($type = $request->query('type')) {
            $q->where('type', $type);
        }

        return response()->json($q->paginate($this->perPage($request)));
    }

    public function store(PropertyRequest $request): JsonResponse
    {
        $property = Property::create($request->validated());

        return response()->json(['data' => $property], 201);
    }

    public function show(Property $property): JsonResponse
    {
        $this->authorize('view', $property);
        $property->load(['contracts' => fn ($q) => $q->visibleTo(request()->user())->with('parties')->orderByDesc('start_date')]);

        return response()->json(['data' => array_merge($property->withoutRelations()->toArray(), [
            'contracts' => $property->contracts->map(fn ($c) => [
                'id' => $c->id,
                'status' => $c->status,
                'start_date' => $c->start_date?->toDateString(),
                'end_date' => $c->end_date?->toDateString(),
                'tenant' => $c->partiesByRole('locatario')->first()?->full_name,
                'rent_amount' => $c->rent_amount,
                'rent_currency' => $c->rent_currency,
            ]),
        ])]);
    }

    public function update(PropertyRequest $request, Property $property): JsonResponse
    {
        $this->authorize('update', $property);
        $property->update($request->validated());

        return response()->json(['data' => $property]);
    }

    public function destroy(Property $property): JsonResponse
    {
        $this->authorize('delete', $property);
        if ($property->contracts()->exists()) {
            return response()->json(['message' => 'No se puede eliminar: el inmueble tiene contratos asociados.'], 422);
        }
        $property->delete();

        return response()->json(['message' => 'Inmueble eliminado.']);
    }
}
