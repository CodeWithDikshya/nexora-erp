<?php

namespace App\Models;

use App\Enums\AdjustmentReason;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockAdjustment extends TenantModel
{
    protected function casts(): array
    {
        return [
            'quantity_change' => 'decimal:3',
            'reason' => AdjustmentReason::class,
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
