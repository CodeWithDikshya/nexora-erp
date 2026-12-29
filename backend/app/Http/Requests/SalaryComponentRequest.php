<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class SalaryComponentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', TenantRule::unique('salary_components', 'name', $this->route('id'))],
            'type' => ['required', 'in:allowance,deduction'],
            'calculation' => ['required', 'in:fixed,percent_of_basic'],
            'affects_taxable_income' => ['required', 'boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
