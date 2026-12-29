<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class LeaveTypeRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120', TenantRule::unique('leave_types', 'name', $this->route('id'))],
            'days_per_year' => ['required', 'decimal:0,1', 'between:0,365'],
            'is_paid' => ['required', 'boolean'],
            'is_active' => ['boolean'],
        ];
    }
}
