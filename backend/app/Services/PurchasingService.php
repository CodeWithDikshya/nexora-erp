<?php

namespace App\Services;

use App\Enums\PurchaseOrderStatus as S;
use App\Enums\RequisitionStatus;
use App\Enums\StockMovementType;
use App\Events\PurchaseOrderStatusChanged;
use App\Exceptions\BusinessRuleException;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\PurchaseRequisition;
use App\Models\User;
use App\Support\DocumentCalculator;
use App\Support\Money;
use App\Support\Status;
use Brick\Math\RoundingMode;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PurchasingService
{
    public function __construct(
        private readonly StockService $stock,
        private readonly NumberGenerator $numbers,
        private readonly AuditLogger $audit,
        private readonly ApprovalGuard $approvals,
    ) {}

    /** @param array<string, mixed> $data */
    public function createRequisition(array $data, User $user): PurchaseRequisition
    {
        return DB::transaction(function () use ($data, $user) {
            $requisition = PurchaseRequisition::create(['number' => $this->numbers->document('REQ'), 'note' => $data['note'] ?? null, 'created_by' => $user->id]);
            $requisition->items()->createMany($data['items']);

            return $requisition;
        });
    }

    public function reviewRequisition(PurchaseRequisition $requisition, bool $approve, User $user): PurchaseRequisition
    {
        return DB::transaction(function () use ($requisition, $approve, $user) {
            $requisition = PurchaseRequisition::lockForUpdate()->findOrFail($requisition->id);
            Status::require($requisition, 'review this requisition', RequisitionStatus::Pending);
            $self = $approve && $this->approvals->check($requisition, $user);
            $requisition->update(['status' => $approve ? RequisitionStatus::Approved : RequisitionStatus::Rejected, 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
            $this->audit->record($approve ? 'requisition.approved' : 'requisition.rejected', $requisition, $self ? ['self_approved' => true] : []);

            return $requisition;
        });
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, User $user): PurchaseOrder
    {
        return DB::transaction(function () use ($data, $user) {
            if ($id = $data['purchase_requisition_id'] ?? null) {
                $requisition = PurchaseRequisition::lockForUpdate()->findOrFail($id);
                Status::require($requisition, 'order from this requisition', RequisitionStatus::Approved);
                $requisition->update(['status' => RequisitionStatus::Ordered]);
            }
            $order = PurchaseOrder::create([
                ...Arr::except($data, 'items'), ...$this->price($data['items'], $lines),
                'number' => $this->numbers->document('PO'), 'created_by' => $user->id,
            ]);
            $order->items()->createMany($lines);
            $this->audit->record('purchase_order.created', $order, ['total' => $order->total]);

            return $order;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(PurchaseOrder $order, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $data) {
            $order = $this->lock($order);
            Status::require($order, 'edit this order', S::Draft, S::Rejected);
            $totals = $this->price($data['items'], $lines);
            $this->audit->update('purchase_order.updated', $order, [...Arr::except($data, ['items', 'purchase_requisition_id']), ...$totals, 'status' => S::Draft]);
            $order->items()->delete();
            $order->items()->createMany($lines);

            return $order;
        });
    }

    public function submit(PurchaseOrder $order): PurchaseOrder
    {
        return $this->transition($order, 'submit this order', [S::Draft], S::Submitted);
    }

    public function approve(PurchaseOrder $order, User $user): PurchaseOrder
    {
        return $this->transition($order, 'approve this order', [S::Submitted], S::Approved, $user);
    }

    public function reject(PurchaseOrder $order): PurchaseOrder
    {
        return $this->transition($order, 'reject this order', [S::Submitted], S::Rejected);
    }

    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        return $this->transition($order, 'cancel this order', [S::Draft, S::Submitted, S::Approved, S::Rejected], S::Cancelled);
    }

    /**
     * Receive goods against an approved order. This is the only purchasing step that adds stock.
     *
     * @param  array{request_key: string, note?: ?string, items: list<array{purchase_order_item_id: int, quantity: string}>}  $data
     */
    public function receive(PurchaseOrder $order, array $data, User $user): GoodsReceipt
    {
        return DB::transaction(function () use ($order, $data, $user) {
            $order = $this->lock($order);
            if ($existing = GoodsReceipt::firstWhere('request_key', $data['request_key'])) {
                return $existing; // the same form was sent twice
            }
            Status::require($order, 'receive goods', S::Approved, S::PartiallyReceived);

            $items = $order->items()->orderBy('product_id')->get()->keyBy('id');
            $quantities = collect($data['items'])->pluck('quantity', 'purchase_order_item_id');
            if ($quantities->keys()->diff($items->keys())->isNotEmpty()) {
                throw new BusinessRuleException('One of these lines is not on this purchase order.', 'unknown_line', 422);
            }

            $receipt = GoodsReceipt::create([
                'number' => $this->numbers->document('GRN'), 'purchase_order_id' => $order->id,
                'request_key' => $data['request_key'], 'note' => $data['note'] ?? null, 'created_by' => $user->id,
            ]);

            foreach ($items as $item) {
                $quantity = Money::of($quantities->get($item->id));
                if (! $quantity->isPositive()) {
                    continue;
                }
                $received = Money::of($item->received_quantity)->plus($quantity);
                if ($received->isGreaterThan($item->quantity)) {
                    $left = Money::of($item->quantity)->minus($item->received_quantity)->strippedOfTrailingZeros();
                    throw new BusinessRuleException("Only {$left} of {$item->description} is still to be received.", 'over_receipt', 422);
                }
                $item->update(['received_quantity' => (string) $received]);
                $receipt->items()->create(['purchase_order_item_id' => $item->id, 'quantity' => (string) $quantity]);
                $unitCost = Money::of($item->line_total)->minus($item->tax_amount)->dividedBy($item->quantity, 4, RoundingMode::HalfUp);
                $this->stock->move($item->product_id, $order->warehouse_id, $quantity, StockMovementType::Receipt, $receipt, (string) $unitCost);
            }

            $complete = $items->every(fn ($item) => Money::of($item->received_quantity)->isEqualTo($item->quantity));
            $order->update([
                'status' => $complete ? S::Received : S::PartiallyReceived,
                'received_value' => Money::sum($items->map(fn ($i) => Money::share($i->line_total, $i->received_quantity, $i->quantity))),
            ]);
            $this->audit->record('purchase_order.goods_received', $order, ['receipt' => $receipt->number, 'status' => $order->status->value]);
            PurchaseOrderStatusChanged::dispatch($order);

            return $receipt;
        });
    }

    /** @param list<S> $from */
    private function transition(PurchaseOrder $order, string $action, array $from, S $to, ?User $approver = null): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $action, $from, $to, $approver) {
            $order = $this->lock($order);
            Status::require($order, $action, ...$from);
            $self = $approver && $this->approvals->check($order, $approver);
            $order->update(['status' => $to, ...($approver ? ['approved_by' => $approver->id, 'approved_at' => now()] : [])]);
            $this->audit->record("purchase_order.{$to->value}", $order, $self ? ['self_approved' => true] : []);
            PurchaseOrderStatusChanged::dispatch($order);

            return $order;
        });
    }

    private function lock(PurchaseOrder $order): PurchaseOrder
    {
        return PurchaseOrder::lockForUpdate()->findOrFail($order->id);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<array<string, mixed>>|null  $lines
     * @return array<string, string>
     */
    private function price(array $items, ?array &$lines): array
    {
        $products = Product::with('taxRate')->findMany(array_column($items, 'product_id'))->keyBy('id');
        $result = DocumentCalculator::calculate(array_map(fn (array $item) => [
            ...$item,
            'description' => $products[$item['product_id']]->name,
            'tax_percent' => $products[$item['product_id']]->taxRate?->rate ?? 0,
        ], $items));
        $lines = $result['lines'];

        return Arr::except($result, 'lines');
    }
}
