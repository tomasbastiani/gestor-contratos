<?php

namespace App\Http\Requests;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContractUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $max = (int) config('contracts.upload_max_kb');

        return [
            'files' => ['required', 'array', 'min:1', 'max:50'],
            'files.*' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', "max:$max"],
            'relation' => ['nullable', Rule::in(['original', 'addendum'])],
            'parent_contract_id' => [
                'nullable', 'required_if:relation,addendum', 'integer',
                Rule::exists('contracts', 'id')->where('company_id', CompanyContext::id()),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'files.*.mimes' => 'Solo se aceptan archivos PDF.',
            'files.*.mimetypes' => 'Solo se aceptan archivos PDF.',
            'files.*.max' => 'Cada archivo puede pesar como máximo '.round(config('contracts.upload_max_kb') / 1024).' MB.',
            'parent_contract_id.required_if' => 'Elegí el contrato al que corresponde la adenda.',
        ];
    }
}
