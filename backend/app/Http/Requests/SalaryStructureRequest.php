<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class SalaryStructureRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'basic_salary' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'items' => ['present', 'array', 'max:30'],
            'items.*.salary_component_id' => ['required', 'integer', 'distinct', TenantRule::exists('salary_components')],
            'items.*.value' => ['required', 'decimal:0,2', 'between:0,9999999999'],
        ];
    }
}
