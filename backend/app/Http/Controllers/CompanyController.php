<?php

namespace App\Http\Controllers;

use App\Http\Requests\CompanyRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($request->user()->company)]);
    }

    public function update(CompanyRequest $request): JsonResponse
    {
        $company = $request->user()->company;
        $company->fill($request->validated());
        $company->save();

        return response()->json(['data' => $this->payload($company->fresh())]);
    }

    private function payload($company): array
    {
        return [
            'id' => $company->id,
            'name' => $company->name,
            'cuit' => $company->cuit,
            'address' => $company->address,
            'phone' => $company->phone,
            'email' => $company->email,
            'timezone' => $company->timezone,
            'ai_enabled' => $company->ai_enabled,
            'ai_available' => filled(config('contracts.ai.anthropic.api_key')) && filled(config('contracts.ai.anthropic.model')),
            'alert_settings' => $company->alert_settings ?: config('contracts.default_alert_settings'),
            'critical_fields' => $company->criticalFields(),
            'available_critical_fields' => config('contracts.available_critical_fields'),
            'agents_see_only_assigned' => $company->agents_see_only_assigned,
            'validate_all_threshold' => $company->validateAllThreshold(),
            'legal_notice' => config('contracts.legal_notice'),
        ];
    }
}
