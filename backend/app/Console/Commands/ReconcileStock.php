<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Proves that every stock balance equals the sum of its ledger. */
class ReconcileStock extends Command
{
    protected $signature = 'stock:reconcile';

    protected $description = 'Compare stock balances with the stock ledger in every organization';

    public function handle(): int
    {
        $differences = DB::table('stock_levels as l')
            ->leftJoinSub(DB::table('stock_movements')->selectRaw('product_id, warehouse_id, SUM(quantity) AS total')->groupBy('product_id', 'warehouse_id'), 'm',
                fn ($join) => $join->on('m.product_id', '=', 'l.product_id')->on('m.warehouse_id', '=', 'l.warehouse_id'))
            ->whereRaw('l.on_hand <> COALESCE(m.total, 0)')
            ->selectRaw('l.organization_id, l.product_id, l.warehouse_id, l.on_hand, COALESCE(m.total, 0) AS ledger')->get();

        if ($differences->isEmpty()) {
            $this->info('Every balance matches the ledger.');

            return self::SUCCESS;
        }
        $this->table(['Organization', 'Product', 'Warehouse', 'On hand', 'Ledger'], $differences->map(fn ($d) => (array) $d));
        Log::critical('Stock balances do not match the ledger.', ['differences' => $differences->count()]);

        return self::FAILURE;
    }
}
