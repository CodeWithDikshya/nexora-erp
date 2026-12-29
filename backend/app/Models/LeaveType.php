<?php

namespace App\Models;

class LeaveType extends TenantModel
{
    protected function casts(): array
    {
        return [
            'days_per_year' => 'decimal:1',
            'is_paid' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
