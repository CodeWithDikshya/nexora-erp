<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PurchaseOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'order_date' => $this->order_date?->toDateString(),
            'expected_date' => $this->expected_date?->toDateString(),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'tax_total' => $this->tax_total,
            'total' => $this->total,
            'received_value' => $this->received_value,
            'paid_total' => $this->paid_total,
            'notes' => $this->notes,
            'approved_at' => $this->approved_at,
            'created_at' => $this->created_at,
            'supplier_id' => $this->supplier_id,
            'warehouse_id' => $this->warehouse_id,
            'supplier' => $this->whenLoaded('supplier', fn () => $this->supplier ? ['id' => $this->supplier->id, 'name' => $this->supplier->name] : null),
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? ['id' => $this->warehouse->id, 'name' => $this->warehouse->name] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [...$i->only(['id', 'product_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'discount_amount', 'tax_amount', 'line_total', 'received_quantity']), 'sku' => $i->product?->sku, 'unit' => $i->product?->unit])),
            'receipts' => $this->whenLoaded('receipts', fn () => $this->receipts->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'note' => $r->note, 'created_at' => $r->created_at, 'created_by' => $r->creator?->name, 'items' => $r->items->map(fn ($i) => ['description' => $i->orderItem->description, 'quantity' => $i->quantity])])),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->name),
        ];
    }
}
