<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\ProductCategoryRequest;
use App\Models\ProductCategory;
use Illuminate\Database\Eloquent\Builder;

class ProductCategoryController extends MasterDataController
{
    protected string $model = ProductCategory::class;

    protected string $request = ProductCategoryRequest::class;

    protected function query(): Builder
    {
        return ProductCategory::withCount('products');
    }
}
