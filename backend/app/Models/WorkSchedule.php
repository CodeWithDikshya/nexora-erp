<?php

namespace App\Models;

class WorkSchedule extends TenantModel
{
    protected function casts(): array
    {
        return [
            'working_days' => 'array',
        ];
    }
}
