<?php

namespace App\Http\Requests;

use App\Support\Tenant;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class ExpenseRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'expense_category_id' => ['required', 'integer', TenantRule::exists('expense_categories')],
            'description' => ['required', 'string', 'max:500'],
            'amount' => ['required', 'decimal:0,2', 'gt:0', 'max:9999999999'],
            'expense_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.app(Tenant::class)->today()],
            'attachment' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }
}
