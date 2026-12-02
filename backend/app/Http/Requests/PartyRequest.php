<?php

namespace App\Http\Requests;

use App\Models\Party;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';
        $partyId = $this->route('party')?->id;

        return [
            'kind' => [$req, Rule::in(['person', 'company'])],
            'full_name' => [$req, 'string', 'max:255'],
            'document_type' => ['nullable', Rule::in(Party::DOCUMENT_TYPES), 'required_with:document_number'],
            'document_number' => [
                'nullable', 'string', 'max:30',
                Rule::unique('parties', 'document_number')
                    ->where('company_id', CompanyContext::id())
                    ->where('document_type', $this->input('document_type'))
                    ->ignore($partyId),
            ],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    public function messages(): array
    {
        return ['document_number.unique' => 'Ya existe una persona con ese documento.'];
    }
}
