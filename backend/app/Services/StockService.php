<?php

namespace App\Services;

use App\Enums\AdjustmentReason;
use App\Enums\StockMovementType;
use App\Events\StockBelowReorderLevel;
use App\Exceptions\BusinessRuleException;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\User;
use App\Support\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The only code that changes stock.
 *
 * Every change locks the product, then its warehouse row, updates the balance and
 * writes a ledger line in the caller's transaction. Callers that touch several
 * products must pass them in product id order so two requests cannot deadlock.
 */
class StockService
{
    public function __construct(private readonly NumberGenerator $numbers, private readonly AuditLogger $audit) {}

    public function move(int $productId, int $warehouseId, BigDecimal|string $quantity, StockMovementType $type, ?Model $reference = null, ?string $unitCost = null): StockMovement
    {
        $quantity = Money::of($quantity);
        $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $level = $this->lockLevel($productId, $warehouseId);

        $after = Money::of($level->on_hand)->plus($quantity);
        if ($after->isLessThan(Money::of($level->reserved))) {
            $free = Money::of($level->on_hand)->minus($level->reserved)->strippedOfTrailingZeros();
            throw new BusinessRuleException("Not enough stock of {$product->name}. Available: {$free} {$product->unit}.", 'insufficient_stock');
        }

        $totalBefore = Money::of((string) StockLevel::where('product_id', $productId)->sum('on_hand'));
        if ($type === StockMovementType::Receipt || $type === StockMovementType::Opening) {
            $this->updateAverageCost($product, $totalBefore, $quantity, Money::of($unitCost ?? $product->purchase_price));
        }

        $level->update(['on_hand' => (string) $after]);
        $movement = StockMovement::create([
            'product_id' => $productId,
            'warehouse_id' => $warehouseId,
            'type' => $type,
            'quantity' => (string) $quantity,
            'balance_after' => (string) $after,
            'unit_cost' => $unitCost ?? $product->average_cost,
            'reference_type' => $reference ? class_basename($reference) : null,
            'reference_id' => $reference?->getKey(),
            'reference_number' => $reference?->getAttribute('number'),
            'created_by' => Auth::id(),
        ]);

        $reorder = Money::of($product->reorder_level);
        $isTransfer = in_array($type, [StockMovementType::TransferIn, StockMovementType::TransferOut], true);
        if (! $isTransfer && $reorder->isPositive() && $totalBefore->isGreaterThan($reorder) && $totalBefore->plus($quantity)->isLessThanOrEqualTo($reorder)) {
            StockBelowReorderLevel::dispatch($product);
        }

        return $movement;
    }

    public function reserve(int $productId, int $warehouseId, string $quantity): void
    {
        $product = Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $level = $this->lockLevel($productId, $warehouseId);
        $reserved = Money::of($level->reserved)->plus($quantity);
        if ($reserved->isGreaterThan($level->on_hand)) {
            $free = Money::of($level->on_hand)->minus($level->reserved)->strippedOfTrailingZeros();
            throw new BusinessRuleException("Not enough stock of {$product->name}. Available: {$free} {$product->unit}.", 'insufficient_stock');
        }
        $level->update(['reserved' => (string) $reserved]);
    }

    public function release(int $productId, int $warehouseId, string $quantity): void
    {
        Product::withTrashed()->whereKey($productId)->lockForUpdate()->firstOrFail();
        $level = $this->lockLevel($productId, $warehouseId);
        $level->update(['reserved' => (string) Money::of($level->reserved)->minus($quantity)]);
    }

    /** @param array{product_id: int, warehouse_id: int, quantity_change: string, reason: string, note?: ?string} $data */
    public function adjust(array $data, User $user): StockAdjustment
    {
        return DB::transaction(function () use ($data, $user) {
            $adjustment = StockAdjustment::create([...$data, 'number' => $this->numbers->document('ADJ'), 'created_by' => $user->id]);
            $type = $adjustment->reason === AdjustmentReason::OpeningStock ? StockMovementType::Opening : StockMovementType::Adjustment;
            $this->move($adjustment->product_id, $adjustment->warehouse_id, $adjustment->quantity_change, $type, $adjustment);
            $this->audit->record('inventory.adjusted', $adjustment, [
                'product' => $adjustment->product->sku, 'quantity_change' => $adjustment->quantity_change, 'reason' => $adjustment->reason->value,
            ]);

            return $adjustment;
        });
    }

    /** @param array{from_warehouse_id: int, to_warehouse_id: int, note?: ?string, items: list<array{product_id: int, quantity: string}>} $data */
    public function transfer(array $data, User $user): StockTransfer
    {
        return DB::transaction(function () use ($data, $user) {
            $transfer = StockTransfer::create([
                'number' => $this->numbers->document('TRF'),
                'from_warehouse_id' => $data['from_warehouse_id'],
                'to_warehouse_id' => $data['to_warehouse_id'],
                'note' => $data['note'] ?? null,
                'created_by' => $user->id,
            ]);
            $transfer->items()->createMany($data['items']);

            foreach (collect($data['items'])->sortBy('product_id') as $item) {
                $this->move($item['product_id'], $transfer->from_warehouse_id, Money::of($item['quantity'])->negated(), StockMovementType::TransferOut, $transfer);
                $this->move($item['product_id'], $transfer->to_warehouse_id, $item['quantity'], StockMovementType::TransferIn, $transfer);
            }
            $this->audit->record('inventory.transferred', $transfer);

            return $transfer;
        });
    }

    private function lockLevel(int $productId, int $warehouseId): StockLevel
    {
        $key = ['product_id' => $productId, 'warehouse_id' => $warehouseId];
        StockLevel::firstOrCreate($key, ['on_hand' => 0, 'reserved' => 0]);

        return StockLevel::where($key)->lockForUpdate()->firstOrFail();
    }

    /** Moving average, kept per product across all warehouses so transfers never change value. */
    private function updateAverageCost(Product $product, BigDecimal $onHand, BigDecimal $received, BigDecimal $cost): void
    {
        $total = $onHand->plus($received);
        if (! $total->isPositive()) {
            return;
        }
        $value = $onHand->multipliedBy($product->average_cost)->plus($received->multipliedBy($cost));
        $product->update(['average_cost' => (string) $value->dividedBy($total, 4, RoundingMode::HalfUp)]);
    }
}
