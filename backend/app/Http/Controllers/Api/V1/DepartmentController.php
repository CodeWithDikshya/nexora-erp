<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\DepartmentRequest;
use App\Models\Department;
use Illuminate\Database\Eloquent\Builder;

class DepartmentController extends MasterDataController
{
    protected string $model = Department::class;

    protected string $request = DepartmentRequest::class;

    protected function query(): Builder
    {
        return Department::withCount('employees');
    }
}
