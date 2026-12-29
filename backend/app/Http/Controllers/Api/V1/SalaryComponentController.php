<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\SalaryComponentRequest;
use App\Models\SalaryComponent;

class SalaryComponentController extends MasterDataController
{
    protected string $model = SalaryComponent::class;

    protected string $request = SalaryComponentRequest::class;
}
