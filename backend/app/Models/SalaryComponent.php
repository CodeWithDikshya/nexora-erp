<?php

namespace App\Models;

class SalaryComponent extends TenantModel
{
    protected function casts(): array
    {
        return [
            'affects_taxable_income' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
