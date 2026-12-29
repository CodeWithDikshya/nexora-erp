<?php

namespace App\Http\Requests;

use App\Support\Tenant;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class GeneratePayrollRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after:period_start', 'before_or_equal:'.app(Tenant::class)->today()],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && Carbon::parse($this->input('period_start'))->diffInDays($this->input('period_end')) > 31) {
                $validator->errors()->add('period_end', 'A payroll period is one month, at most 32 days.');
            }
        }];
    }
}
