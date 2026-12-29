<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class InvoicePreviewRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['nullable', 'integer', TenantRule::exists('products')],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:9999999'],
            'items.*.unit_price' => ['required', 'decimal:0,2', 'between:0,9999999999'],
            'items.*.discount_percent' => ['nullable', 'decimal:0,3', 'between:0,100'],
            'items.*.tax_rate_id' => ['nullable', 'integer', TenantRule::exists('tax_rates')],
        ];
    }
}
