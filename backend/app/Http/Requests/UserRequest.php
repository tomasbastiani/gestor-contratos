<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isOwner() ?? false;
    }

    public function rules(): array
    {
        $userId = $this->route('user')?->id;
        $creating = $this->isMethod('post');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'email' => [$creating ? 'required' : 'sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'min:8'],
            'role' => [$creating ? 'required' : 'sometimes', Rule::in(['owner', 'agent'])],
            'is_active' => ['sometimes', 'boolean'],
            'daily_digest' => ['sometimes', 'boolean'],
        ];
    }
}
