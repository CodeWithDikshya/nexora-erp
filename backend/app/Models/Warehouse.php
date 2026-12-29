<?php

namespace App\Models;

class Warehouse extends TenantModel
{
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
