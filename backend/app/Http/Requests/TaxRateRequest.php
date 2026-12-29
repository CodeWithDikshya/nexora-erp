<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class TaxRateRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', TenantRule::unique('tax_rates', 'name', $this->route('id'))],
            'rate' => ['required', 'decimal:0,3', 'between:0,100'],
            'is_active' => ['boolean'],
        ];
    }
}
