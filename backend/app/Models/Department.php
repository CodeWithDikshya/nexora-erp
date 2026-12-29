<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends TenantModel
{
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'department_id');
    }
}
