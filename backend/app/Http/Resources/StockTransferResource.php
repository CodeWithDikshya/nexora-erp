<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StockTransferResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'note' => $this->note,
            'created_at' => $this->created_at,
            'from_warehouse' => $this->whenLoaded('fromWarehouse', fn () => $this->fromWarehouse ? ['id' => $this->fromWarehouse->id, 'name' => $this->fromWarehouse->name] : null),
            'to_warehouse' => $this->whenLoaded('toWarehouse', fn () => $this->toWarehouse ? ['id' => $this->toWarehouse->id, 'name' => $this->toWarehouse->name] : null),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => ['id' => $i->id, 'product' => $i->product->only(['id', 'name', 'sku', 'unit']), 'quantity' => $i->quantity])),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
        ];
    }
}
