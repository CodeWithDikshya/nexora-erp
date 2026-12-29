<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class SalesOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', TenantRule::exists('customers', softDeletes: true)],
            'warehouse_id' => ['required', 'integer', TenantRule::exists('warehouses')],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', TenantRule::exists('products', softDeletes: true)],
            'items.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:9999999'],
            'items.*.discount_percent' => ['nullable', 'decimal:0,3', 'between:0,100'],
        ];
    }
}
