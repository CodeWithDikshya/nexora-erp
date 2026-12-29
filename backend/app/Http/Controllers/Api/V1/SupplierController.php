<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\PartyRequest;
use App\Models\Supplier;

class SupplierController extends MasterDataController
{
    protected string $model = Supplier::class;

    protected string $request = PartyRequest::class;

    protected array $search = ['name', 'contact_person', 'email', 'phone'];

    protected array $filter = ['is_active'];
}
