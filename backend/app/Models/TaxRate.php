<?php

namespace App\Models;

class TaxRate extends TenantModel
{
    protected function casts(): array
    {
        return [
            'rate' => 'decimal:3',
            'is_active' => 'boolean',
        ];
    }
}
