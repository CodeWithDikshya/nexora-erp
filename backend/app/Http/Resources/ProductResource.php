<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description,
            'unit' => $this->unit,
            'product_category_id' => $this->product_category_id,
            'tax_rate_id' => $this->tax_rate_id,
            'purchase_price' => $this->purchase_price,
            'selling_price' => $this->selling_price,
            'average_cost' => $this->average_cost,
            'reorder_level' => $this->reorder_level,
            'is_active' => $this->is_active,
            'has_image' => $this->image_path !== null,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null),
            'tax_rate' => $this->whenLoaded('taxRate', fn () => $this->taxRate?->only(['id', 'name', 'rate'])),
            'on_hand' => $this->whenHas('stock_levels_sum_on_hand', fn ($value) => $value ?? '0.000'),
            'reserved' => $this->whenHas('stock_levels_sum_reserved', fn ($value) => $value ?? '0.000'),
            'stock_levels' => $this->whenLoaded('stockLevels', fn () => $this->stockLevels->map(fn ($l) => ['warehouse_id' => $l->warehouse_id, 'warehouse' => $l->warehouse->name, 'on_hand' => $l->on_hand, 'reserved' => $l->reserved])),
        ];
    }
}
