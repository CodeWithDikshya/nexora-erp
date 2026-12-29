<?php

namespace App\Http\Requests;

use App\Support\Money;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class PayrollRuleSetRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'effective_from' => ['required', 'date_format:Y-m-d', TenantRule::unique('payroll_rule_sets', 'effective_from', $this->route('id'))],
            'overtime_multiplier' => ['required', 'decimal:0,2', 'between:0,5'],
            'deduct_absence' => ['required', 'boolean'],
            'tax_brackets' => ['required', 'array', 'min:1', 'max:15'],
            'tax_brackets.*.up_to' => ['present', 'nullable', 'decimal:0,2', 'gt:0'],
            'tax_brackets.*.rate' => ['required', 'decimal:0,3', 'between:0,100'],
        ];
    }

    /** Brackets must rise, and only the last one may be open-ended. */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $brackets = array_values($this->input('tax_brackets'));
            $previous = 0;
            foreach ($brackets as $i => $bracket) {
                $last = $i === count($brackets) - 1;
                if (($bracket['up_to'] === null) !== $last) {
                    $validator->errors()->add("tax_brackets.$i.up_to", 'Only the last bracket has no upper limit.');
                } elseif (! $last && Money::of($bracket['up_to'])->isLessThanOrEqualTo($previous)) {
                    $validator->errors()->add("tax_brackets.$i.up_to", 'Each bracket must end above the one before it.');
                }
                $previous = $bracket['up_to'] ?? $previous;
            }
        }];
    }
}
