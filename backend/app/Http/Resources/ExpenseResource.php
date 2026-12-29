<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ExpenseResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'description' => $this->description,
            'amount' => $this->amount,
            'paid_total' => $this->paid_total,
            'expense_date' => $this->expense_date?->toDateString(),
            'status' => $this->status,
            'attachment_name' => $this->attachment_name,
            'review_note' => $this->review_note,
            'expense_category_id' => $this->expense_category_id,
            'created_at' => $this->created_at,
            'created_by_id' => $this->created_by,
            'category' => $this->whenLoaded('category', fn () => $this->category ? ['id' => $this->category->id, 'name' => $this->category->name] : null),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            'created_by' => $this->whenLoaded('creator', fn () => $this->creator?->name),
        ];
    }
}
