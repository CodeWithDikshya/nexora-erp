<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\LeaveTypeRequest;
use App\Models\LeaveType;

class LeaveTypeController extends MasterDataController
{
    protected string $model = LeaveType::class;

    protected string $request = LeaveTypeRequest::class;
}
