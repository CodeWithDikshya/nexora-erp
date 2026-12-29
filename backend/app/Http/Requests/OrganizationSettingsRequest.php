<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OrganizationSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:60'],
            'currency' => ['required', 'string', 'size:3', 'uppercase', 'alpha:ascii'],
            'timezone' => ['required', 'timezone:all'],
            'fiscal_year_start_month' => ['required', 'integer', 'between:1,12'],
            'fiscal_year_start_day' => ['required', 'integer', 'between:1,28'],
            'allow_self_approval' => ['required', 'boolean'],
            'invoice_due_days' => ['required', 'integer', 'between:0,365'],
        ];
    }
}
