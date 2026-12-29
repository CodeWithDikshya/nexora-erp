<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'employee_code' => $this->employee_code,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'full_name' => $this->full_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'gender' => $this->gender,
            'address' => $this->address,
            'emergency_contact_name' => $this->emergency_contact_name,
            'emergency_contact_phone' => $this->emergency_contact_phone,
            'department_id' => $this->department_id,
            'designation_id' => $this->designation_id,
            'joining_date' => $this->joining_date?->toDateString(),
            'left_on' => $this->left_on?->toDateString(),
            'status' => $this->status,
            'user_id' => $this->user_id,
            'department' => $this->whenLoaded('department', fn () => $this->department ? ['id' => $this->department->id, 'name' => $this->department->name] : null),
            'designation' => $this->whenLoaded('designation', fn () => $this->designation ? ['id' => $this->designation->id, 'name' => $this->designation->name] : null),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents->map->only(['id', 'name', 'mime_type', 'size', 'created_at'])),
        ];
    }
}
