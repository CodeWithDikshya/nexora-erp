<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SalaryStructureResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'basic_salary' => $this->basic_salary,
            'effective_from' => $this->effective_from?->toDateString(),
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($i) => ['id' => $i->id, 'salary_component_id' => $i->salary_component_id, 'name' => $i->component->name, 'type' => $i->component->type, 'calculation' => $i->component->calculation, 'value' => $i->value])),
        ];
    }
}
