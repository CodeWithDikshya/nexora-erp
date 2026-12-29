<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class DesignationRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', TenantRule::unique('designations', 'name', $this->route('id'))],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
