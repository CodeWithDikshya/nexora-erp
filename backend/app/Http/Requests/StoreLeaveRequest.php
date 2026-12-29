<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreLeaveRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'leave_type_id' => ['required', 'integer', TenantRule::exists('leave_types')],
            'start_date' => ['required', 'date_format:Y-m-d'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }

    /** Balances are yearly, so one request stays inside one calendar year. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && substr((string) $this->input('start_date'), 0, 4) !== substr((string) $this->input('end_date'), 0, 4)) {
                $validator->errors()->add('end_date', 'Split leave that crosses the new year into two requests.');
            }
        }];
    }
}
