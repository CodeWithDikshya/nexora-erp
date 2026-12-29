<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\DesignationRequest;
use App\Models\Designation;
use Illuminate\Database\Eloquent\Builder;

class DesignationController extends MasterDataController
{
    protected string $model = Designation::class;

    protected string $request = DesignationRequest::class;

    protected function query(): Builder
    {
        return Designation::withCount('employees');
    }
}
