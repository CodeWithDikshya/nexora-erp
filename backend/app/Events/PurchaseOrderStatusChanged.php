<?php

namespace App\Events;

use App\Models\PurchaseOrder;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class PurchaseOrderStatusChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly PurchaseOrder $order) {}
}
