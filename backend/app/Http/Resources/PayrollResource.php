<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayrollResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'period_start' => $this->period_start?->toDateString(),
            'period_end' => $this->period_end?->toDateString(),
            'status' => $this->status,
            'employee_count' => $this->employee_count,
            'gross_total' => $this->gross_total,
            'deduction_total' => $this->deduction_total,
            'tax_total' => $this->tax_total,
            'net_total' => $this->net_total,
            'approved_at' => $this->approved_at,
            'paid_at' => $this->paid_at,
            'created_at' => $this->created_at,
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
            'approved_by' => $this->whenLoaded('approver', fn () => $this->approver?->name),
            'rule_set' => $this->whenLoaded('ruleSet', fn () => $this->ruleSet->name),
        ];
    }
}
