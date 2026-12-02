<?php

namespace App\Http\Requests;

use App\Models\ContractEvent;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        $rules = [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'cuit' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'ai_enabled' => ['sometimes', 'boolean'],
            'agents_see_only_assigned' => ['sometimes', 'boolean'],
            'validate_all_threshold' => ['sometimes', 'numeric', 'min:0', 'max:1'],
            'critical_fields' => ['sometimes', 'array'],
            'critical_fields.*' => ['string', Rule::in(config('contracts.available_critical_fields'))],
            'alert_settings' => ['sometimes', 'array'],
        ];
        foreach (ContractEvent::TYPES as $type) {
            $rules["alert_settings.$type"] = ['sometimes', 'array', 'max:10'];
            $rules["alert_settings.$type.*"] = ['integer', 'min:0', 'max:730'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'alert_settings.*.*.integer' => 'Las anticipaciones deben ser números enteros de días.',
            'critical_fields.*.in' => 'Campo crítico no válido.',
        ];
    }
}
