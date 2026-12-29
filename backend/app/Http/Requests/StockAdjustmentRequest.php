<?php

namespace App\Http\Requests;

use App\Enums\AdjustmentReason;
use App\Support\TenantRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAdjustmentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', TenantRule::exists('products', softDeletes: true)],
            'warehouse_id' => ['required', 'integer', TenantRule::exists('warehouses')],
            'quantity_change' => ['required', 'decimal:0,3', 'not_in:0', 'between:-9999999,9999999', Rule::when($this->input('reason') === 'opening_stock', 'gt:0')],
            'reason' => ['required', Rule::enum(AdjustmentReason::class)],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
