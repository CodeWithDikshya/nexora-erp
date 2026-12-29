<?php

namespace App\Models;

class PayrollItem extends TenantModel
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
        ];
    }
}
