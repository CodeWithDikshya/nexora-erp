<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class PurchaseOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'integer', TenantRule::exists('suppliers', softDeletes: true)],
            'warehouse_id' => ['required', 'integer', TenantRule::exists('warehouses')],
            'purchase_requisition_id' => ['nullable', 'integer', TenantRule::exists('purchase_requisitions')],
            'order_date' => ['required', 'date_format:Y-m-d'],
            'expected_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', TenantRule::exists('products', softDeletes: true)],
            'items.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:9999999'],
            'items.*.unit_price' => ['required', 'decimal:0,2', 'between:0,9999999999'],
            'items.*.discount_percent' => ['nullable', 'decimal:0,3', 'between:0,100'],
        ];
    }
}
