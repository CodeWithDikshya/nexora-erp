<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\WarehouseRequest;
use App\Models\Warehouse;

class WarehouseController extends MasterDataController
{
    protected string $model = Warehouse::class;

    protected string $request = WarehouseRequest::class;

    protected array $filter = ['is_active'];
}
