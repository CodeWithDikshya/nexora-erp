<?php

namespace App\Http\Resources;

use App\Enums\InvoiceStatus;
use App\Support\Money;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InvoiceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'issue_date' => $this->issue_date?->toDateString(),
            'due_date' => $this->due_date?->toDateString(),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'tax_total' => $this->tax_total,
            'total' => $this->total,
            'paid_total' => $this->paid_total,
            'notes' => $this->notes,
            'void_reason' => $this->void_reason,
            'created_at' => $this->created_at,
            'customer_id' => $this->customer_id,
            'sales_order_id' => $this->sales_order_id,
            'balance' => Money::round(Money::of($this->total)->minus($this->paid_total)),
            'is_overdue' => in_array($this->status, [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid], true) && $this->due_date?->toDateString() < app(Tenant::class)->today(),
            'customer' => $this->whenLoaded('customer', fn () => $this->customer->only(['id', 'name', 'email', 'phone', 'address', 'tax_number'])),
            'sales_order' => $this->whenLoaded('salesOrder', fn () => $this->salesOrder?->only(['id', 'number'])),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [...$i->only(['id', 'product_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'discount_amount', 'tax_amount', 'line_total']), 'sku' => $i->product?->sku, 'unit' => $i->product?->unit])),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
        ];
    }
}
