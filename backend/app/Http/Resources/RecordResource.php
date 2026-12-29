<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** Plain reference data, such as departments and warehouses, that has nothing to hide or reshape. */
class RecordResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return Arr::except(parent::toArray($request), ['organization_id', 'deleted_at']);
    }
}
