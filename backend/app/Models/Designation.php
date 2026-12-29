<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class Designation extends TenantModel
{
    public function employees(): HasMany
    {
        return $this->hasMany(Employee::class, 'designation_id');
    }
}
