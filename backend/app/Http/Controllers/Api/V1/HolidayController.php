<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\HolidayRequest;
use App\Models\Holiday;

class HolidayController extends MasterDataController
{
    protected string $model = Holiday::class;

    protected string $request = HolidayRequest::class;

    protected array $sort = ['date'];

    protected string $default = 'date';
}
