<?php

namespace App\Http\Requests;

use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;

class StockTransferRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_warehouse_id' => ['required', 'integer', TenantRule::exists('warehouses')],
            'to_warehouse_id' => ['required', 'integer', 'different:from_warehouse_id', TenantRule::exists('warehouses')],
            'note' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.product_id' => ['required', 'integer', 'distinct', TenantRule::exists('products', softDeletes: true)],
            'items.*.quantity' => ['required', 'decimal:0,3', 'gt:0', 'max:9999999'],
        ];
    }
}
