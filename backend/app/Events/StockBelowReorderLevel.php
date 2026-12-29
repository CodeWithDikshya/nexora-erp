<?php

namespace App\Events;

use App\Models\Product;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

class StockBelowReorderLevel implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(public readonly Product $product) {}
}
