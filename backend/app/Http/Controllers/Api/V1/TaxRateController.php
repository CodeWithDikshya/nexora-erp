<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\TaxRateRequest;
use App\Models\TaxRate;

class TaxRateController extends MasterDataController
{
    protected string $model = TaxRate::class;

    protected string $request = TaxRateRequest::class;
}
