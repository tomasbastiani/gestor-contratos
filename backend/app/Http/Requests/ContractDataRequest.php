<?php

namespace App\Http\Requests;

use App\Models\Contract;
use App\Models\Party;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Alta manual y edición directa de contratos. Los valores de cada campo
 * se normalizan y validan en ContractWriter según FieldSchema.
 */
class ContractDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $companyId = CompanyContext::id();

        return [
            'fields' => ['sometimes', 'array'],
            'parties' => ['sometimes', 'nullable', 'array', 'max:20'],
            'parties.*.role' => ['required', Rule::in(Contract::PARTY_ROLES)],
            'parties.*.full_name' => ['required', 'string', 'max:255'],
            'parties.*.kind' => ['nullable', Rule::in(['person', 'company'])],
            'parties.*.document_type' => ['nullable', Rule::in(Party::DOCUMENT_TYPES)],
            'parties.*.document_number' => ['nullable', 'string', 'max:30'],
            'parties.*.signer' => ['nullable', 'boolean'],
            'property' => ['sometimes', 'nullable', 'array'],
            'property.id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $companyId)],
            'property.address_line' => [$this->filled('property') ? 'required_without:property.id' : 'nullable', 'nullable', 'string', 'max:255'],
            'property.unit' => ['nullable', 'string', 'max:50'],
            'property.city' => ['nullable', 'string', 'max:120'],
            'property.province' => ['nullable', 'string', 'max:120'],
            'property.type' => ['nullable', Rule::in(['vivienda', 'comercial', 'cochera', 'oficina', 'otro'])],
            'responsible_user_id' => ['sometimes', 'nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $companyId)],
        ];
    }

    public function attributes(): array
    {
        return [
            'parties.*.full_name' => 'nombre de la parte',
            'parties.*.role' => 'rol de la parte',
            'property.address_line' => 'dirección del inmueble',
        ];
    }
}
