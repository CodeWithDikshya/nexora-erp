<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductCategory extends TenantModel
{
    protected $table = 'product_categories';

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
