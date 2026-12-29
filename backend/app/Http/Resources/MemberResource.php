<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A user seen from inside one organization. */
class MemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->user->name,
            'email' => $this->user->email,
            'is_active' => $this->is_active,
            'last_login_at' => $this->user->last_login_at,
            'roles' => $this->roles->map->only(['key', 'name']),
        ];
    }
}
