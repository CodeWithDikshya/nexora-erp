<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PayslipResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'payroll_id' => $this->payroll_id,
            'basic_salary' => $this->basic_salary,
            'gross_pay' => $this->gross_pay,
            'total_deductions' => $this->total_deductions,
            'tax' => $this->tax,
            'net_pay' => $this->net_pay,
            'calculation' => $this->calculation,
            'employee' => $this->whenLoaded('employee', fn () => ['id' => $this->employee->id, 'name' => $this->employee->full_name, 'employee_code' => $this->employee->employee_code]),
            'items' => $this->whenLoaded('items', fn () => $this->items->map->only(['id', 'type', 'name', 'amount'])),
            'payroll' => $this->whenLoaded('payroll', fn () => ['number' => $this->payroll->number, 'period_start' => $this->payroll->period_start->toDateString(), 'period_end' => $this->payroll->period_end->toDateString(), 'status' => $this->payroll->status]),
        ];
    }
}
