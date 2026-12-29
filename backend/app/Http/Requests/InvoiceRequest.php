<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class InvoiceRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', TenantRule::exists('customers', softDeletes: true)],
            'due_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['nullable', 'integer', TenantRule::exists('products')],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:9999999'],
            'items.*.unit_price' => ['required', 'decimal:0,2', 'between:0,9999999999'],
            'items.*.discount_percent' => ['nullable', 'decimal:0,3', 'between:0,100'],
            'items.*.tax_rate_id' => ['nullable', 'integer', TenantRule::exists('tax_rates')],
        ];
    }
}
