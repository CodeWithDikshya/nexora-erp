<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrganizationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'email' => $this->email,
            'currency' => $this->currency,
            'timezone' => $this->timezone,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'plan' => $this->whenLoaded('subscription', fn () => $this->subscription?->plan->only(['id', 'name'])),
            'users_count' => $this->whenCounted('memberships'),
        ];
    }
}
