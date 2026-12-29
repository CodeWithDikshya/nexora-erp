<?php

namespace App\Http\Requests;

use App\Enums\EmployeeStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class EmployeeStatusRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::enum(EmployeeStatus::class)],
            'left_on' => ['nullable', 'required_if:status,left', 'date_format:Y-m-d', 'after_or_equal:'.$this->route('employee')->joining_date->toDateString()],
        ];
    }
}
