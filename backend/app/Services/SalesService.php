<?php

namespace App\Services;

use App\Enums\InvoiceStatus;
use App\Enums\SalesOrderStatus as S;
use App\Enums\StockMovementType;
use App\Exceptions\BusinessRuleException;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Support\DocumentCalculator;
use App\Support\Money;
use App\Support\Status;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class SalesService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly NumberGenerator $numbers,
        private readonly AuditLogger $audit,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $user): SalesOrder
    {
        return DB::transaction(function () use ($data, $user) {
            $order = SalesOrder::create([
                ...Arr::except($data, 'items'), ...$this->price($data['items'], $lines),
                'number' => $this->numbers->document('SO'), 'created_by' => $user->id,
            ]);
            $order->items()->createMany($lines);
            $this->audit->record('sales_order.created', $order, ['total' => $order->total]);

            return $order;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(SalesOrder $order, array $data): SalesOrder
    {
        return DB::transaction(function () use ($order, $data) {
            $order = $this->lock($order);
            Status::require($order, 'edit this order', S::Draft);
            $totals = $this->price($data['items'], $lines);
            $this->audit->update('sales_order.updated', $order, [...Arr::except($data, 'items'), ...$totals]);
            $order->items()->delete();
            $order->items()->createMany($lines);

            return $order;
        });
    }

    /** Reserve stock for every line. Nothing leaves the warehouse yet. */
    public function confirm(SalesOrder $order): SalesOrder
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            Status::require($order, 'confirm this order', S::Draft);
            foreach ($order->items()->orderBy('product_id')->get() as $item) {
                $this->stock->reserve($item->product_id, $order->warehouse_id, $item->quantity);
            }
            $order->update(['status' => S::Confirmed, 'confirmed_at' => now()]);
            $this->audit->record('sales_order.confirmed', $order);

            return $order;
        });
    }

    public function cancel(SalesOrder $order): SalesOrder
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            Status::require($order, 'cancel this order', S::Draft, S::Confirmed);
            if ($order->invoices()->where('status', '!=', InvoiceStatus::Void)->exists()) {
                throw new BusinessRuleException('Void the invoice for this order before cancelling it.', 'invoice_exists');
            }
            if ($order->status === S::Confirmed) {
                foreach ($order->items()->orderBy('product_id')->get() as $item) {
                    $this->stock->release($item->product_id, $order->warehouse_id, $item->quantity);
                }
            }
            $order->update(['status' => S::Cancelled]);
            $this->audit->record('sales_order.cancelled', $order);

            return $order;
        });
    }

    /** @param array{request_key: string, note?: ?string, items: list<array{sales_order_item_id: int, quantity: string}>} $data */
    public function deliver(SalesOrder $order, array $data, User $user): Delivery
    {
        return DB::transaction(function () use ($order, $data, $user) {
            $order = $this->lock($order);
            if ($existing = Delivery::firstWhere('request_key', $data['request_key'])) {
                return $existing;
            }
            Status::require($order, 'deliver this order', S::Confirmed, S::PartiallyDelivered);

            $items = $order->items()->orderBy('product_id')->get()->keyBy('id');
            $quantities = collect($data['items'])->pluck('quantity', 'sales_order_item_id');
            if ($quantities->keys()->diff($items->keys())->isNotEmpty()) {
                throw new BusinessRuleException('One of these lines is not on this sales order.', 'unknown_line', 422);
            }

            $delivery = Delivery::create([
                'number' => $this->numbers->document('DN'), 'sales_order_id' => $order->id,
                'request_key' => $data['request_key'], 'note' => $data['note'] ?? null, 'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                $quantity = Money::of($quantities->get($item->id));
                if (! $quantity->isPositive()) {
                    continue;
                }
                $delivered = Money::of($item->delivered_quantity)->plus($quantity);
                if ($delivered->isGreaterThan($item->quantity)) {
                    $left = Money::of($item->quantity)->minus($item->delivered_quantity)->strippedOfTrailingZeros();
                    throw new BusinessRuleException("Only {$left} of {$item->description} is still to be delivered.", 'over_delivery', 422);
                }
                $item->update(['delivered_quantity' => (string) $delivered]);
                $delivery->items()->create(['sales_order_item_id' => $item->id, 'quantity' => (string) $quantity]);
                $this->stock->release($item->product_id, $order->warehouse_id, (string) $quantity);
                $this->stock->move($item->product_id, $order->warehouse_id, $quantity->negated(), StockMovementType::Delivery, $delivery);
            }

            $complete = $items->every(fn ($item) => Money::of($item->delivered_quantity)->isEqualTo($item->quantity));
            $order->update(['status' => $complete ? S::Delivered : S::PartiallyDelivered]);
            $this->audit->record('sales_order.delivered', $order, ['delivery' => $delivery->number, 'status' => $order->status->value]);

            return $delivery;
        });
    }

    private function lock(SalesOrder $order): SalesOrder
    {
        return SalesOrder::lockForUpdate()->findOrFail($order->id);
    }

    /**
     * Prices and tax come from the product record, never from the request.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>|null  $lines
     * @return array<string, string>
     */
    public function price(array $items, ?array &$lines = null): array
    {
        $products = Product::with('taxRate')->findMany(array_column($items, 'product_id'))->keyBy('id');
        $result = DocumentCalculator::calculate(array_map(fn (array $item) => [
            ...$item,
            'description' => $products[$item['product_id']]->name,
            'unit_price' => $products[$item['product_id']]->selling_price,
            'tax_percent' => $products[$item['product_id']]->taxRate?->rate ?? 0,
        ], $items));
        $lines = $result['lines'];

        return Arr::except($result, 'lines');
    }
}
