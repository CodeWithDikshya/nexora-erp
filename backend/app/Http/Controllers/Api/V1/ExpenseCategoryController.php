<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\ExpenseCategoryRequest;
use App\Models\ExpenseCategory;

class ExpenseCategoryController extends MasterDataController
{
    protected string $model = ExpenseCategory::class;

    protected string $request = ExpenseCategoryRequest::class;
}
