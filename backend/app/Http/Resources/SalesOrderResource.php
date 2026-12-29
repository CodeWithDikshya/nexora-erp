<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalesOrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'order_date' => $this->order_date?->toDateString(),
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discount_total,
            'tax_total' => $this->tax_total,
            'total' => $this->total,
            'notes' => $this->notes,
            'confirmed_at' => $this->confirmed_at,
            'created_at' => $this->created_at,
            'customer_id' => $this->customer_id,
            'warehouse_id' => $this->warehouse_id,
            'customer' => $this->whenLoaded('customer', fn () => $this->customer ? ['id' => $this->customer->id, 'name' => $this->customer->name] : null),
            'warehouse' => $this->whenLoaded('warehouse', fn () => $this->warehouse ? ['id' => $this->warehouse->id, 'name' => $this->warehouse->name] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => [...$i->only(['id', 'product_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'discount_amount', 'tax_amount', 'line_total', 'delivered_quantity']), 'sku' => $i->product?->sku, 'unit' => $i->product?->unit])),
            'deliveries' => $this->whenLoaded('deliveries', fn () => $this->deliveries->map(fn ($d) => ['id' => $d->id, 'number' => $d->number, 'note' => $d->note, 'created_at' => $d->created_at, 'created_by' => $d->creator?->name, 'items' => $d->items->map(fn ($i) => ['description' => $i->orderItem->description, 'quantity' => $i->quantity])])),
            'invoices' => $this->whenLoaded('invoices', fn () => $this->invoices->map->only(['id', 'number', 'status', 'total', 'paid_total'])),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
        ];
    }
}
