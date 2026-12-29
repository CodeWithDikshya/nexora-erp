<?php

namespace App\Models;

class PayrollRuleSet extends TenantModel
{
    protected function casts(): array
    {
        return [
            'effective_from' => 'date:Y-m-d',
            'tax_brackets' => 'array',
            'overtime_multiplier' => 'decimal:2',
            'deduct_absence' => 'boolean',
        ];
    }
}
