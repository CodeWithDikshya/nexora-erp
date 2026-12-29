<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class ProductRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sku' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', TenantRule::unique('products', 'sku', $this->route('product')?->id)],
            'name' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'product_category_id' => ['nullable', 'integer', TenantRule::exists('product_categories')],
            'tax_rate_id' => ['nullable', 'integer', TenantRule::exists('tax_rates')],
            'unit' => ['required', 'string', 'max:20'],
            'purchase_price' => ['required', 'decimal:0,2', 'between:0,9999999999'],
            'selling_price' => ['required', 'decimal:0,2', 'between:0,9999999999'],
            'reorder_level' => ['required', 'decimal:0,3', 'between:0,9999999999'],
            'is_active' => ['boolean'],
        ];
    }
}
