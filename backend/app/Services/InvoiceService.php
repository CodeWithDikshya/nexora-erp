<?php

namespace App\Services;

use App\Enums\InvoiceStatus as S;
use App\Enums\SalesOrderStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\Invoice;
use App\Models\SalesOrder;
use App\Models\TaxRate;
use App\Models\User;
use App\Support\DocumentCalculator;
use App\Support\Money;
use App\Support\Status;
use App\Support\Tenant;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(
        private readonly NumberGenerator $numbers,
        private readonly AuditLogger $audit,
        private readonly Tenant $tenant,
    ) {}

    /** @param array<string, mixed> $data */
    public function create(array $data, User $user): Invoice
    {
        return DB::transaction(function () use ($data, $user) {
            $priced = $this->price($data['items']);
            $invoice = Invoice::create([...Arr::except($data, 'items'), ...Arr::except($priced, 'lines'), 'created_by' => $user->id]);
            $invoice->items()->createMany($priced['lines']);
            $this->audit->record('invoice.created', $invoice, ['total' => $invoice->total]);

            return $invoice;
        });
    }

    /** Copies the order's agreed prices, so a later price change does not alter the bill. */
    public function createFromOrder(SalesOrder $order, User $user): Invoice
    {
        return DB::transaction(function () use ($order, $user) {
            $order = SalesOrder::lockForUpdate()->findOrFail($order->id);
            Status::require($order, 'invoice this order', SalesOrderStatus::Confirmed, SalesOrderStatus::PartiallyDelivered, SalesOrderStatus::Delivered);
            if ($order->invoices()->where('status', '!=', S::Void)->exists()) {
                throw new BusinessRuleException('This order already has an invoice.', 'invoice_exists');
            }
            $invoice = Invoice::create([
                'customer_id' => $order->customer_id, 'sales_order_id' => $order->id, 'created_by' => $user->id,
                ...$order->only(['subtotal', 'discount_total', 'tax_total', 'total']),
            ]);
            $invoice->items()->createMany($order->items->map->only([
                'product_id', 'description', 'quantity', 'unit_price', 'discount_percent', 'tax_percent', 'discount_amount', 'tax_amount', 'line_total',
            ])->all());
            $this->audit->record('invoice.created', $invoice, ['total' => $invoice->total, 'sales_order' => $order->number]);

            return $invoice;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Invoice $invoice, array $data): Invoice
    {
        return DB::transaction(function () use ($invoice, $data) {
            $invoice = $this->lock($invoice);
            Status::require($invoice, 'edit this invoice', S::Draft);
            if ($invoice->sales_order_id) {
                throw new BusinessRuleException('This invoice follows its sales order and cannot be edited.', 'linked_to_order');
            }
            $priced = $this->price($data['items']);
            $this->audit->update('invoice.updated', $invoice, [...Arr::except($data, 'items'), ...Arr::except($priced, 'lines')]);
            $invoice->items()->delete();
            $invoice->items()->createMany($priced['lines']);

            return $invoice;
        });
    }

    /** Gives the invoice its number and locks it. */
    public function issue(Invoice $invoice): Invoice
    {
        return DB::transaction(function () use ($invoice) {
            $invoice = $this->lock($invoice);
            Status::require($invoice, 'issue this invoice', S::Draft);
            if (! Money::of($invoice->total)->isPositive()) {
                throw new BusinessRuleException('An invoice with a zero total cannot be issued.', 'zero_total', 422);
            }
            $today = $this->tenant->now();
            $due = $invoice->due_date?->toDateString() ?? $today->addDays((int) $this->tenant->organization()->setting('invoice_due_days'))->toDateString();
            $invoice->update([
                'status' => S::Issued, 'number' => $this->numbers->document('INV'),
                'issue_date' => $today->toDateString(), 'due_date' => max($due, $today->toDateString()),
            ]);
            $this->audit->record('invoice.issued', $invoice, ['total' => $invoice->total]);

            return $invoice;
        });
    }

    public function void(Invoice $invoice, string $reason): Invoice
    {
        return DB::transaction(function () use ($invoice, $reason) {
            $invoice = $this->lock($invoice);
            if ($invoice->status === S::PartiallyPaid || $invoice->status === S::Paid) {
                throw new BusinessRuleException('An invoice with payments cannot be voided.', 'has_payments');
            }
            Status::require($invoice, 'void this invoice', S::Issued);
            $invoice->update(['status' => S::Void, 'void_reason' => $reason]);
            $this->audit->record('invoice.voided', $invoice, ['reason' => $reason]);

            return $invoice;
        });
    }

    /**
     * Shared by the live preview in the form and by saving, so both always agree.
     *
     * @param  list<array<string, mixed>>  $items
     * @return array{lines: list<array<string, mixed>>, subtotal: string, discount_total: string, tax_total: string, total: string}
     */
    public function price(array $items): array
    {
        $rates = TaxRate::findMany(array_filter(array_column($items, 'tax_rate_id')))->keyBy('id');

        return DocumentCalculator::calculate(array_map(fn (array $item) => [
            ...Arr::except($item, 'tax_rate_id'),
            'tax_percent' => isset($item['tax_rate_id']) ? $rates[$item['tax_rate_id']]->rate : 0,
        ], $items));
    }

    private function lock(Invoice $invoice): Invoice
    {
        return Invoice::lockForUpdate()->findOrFail($invoice->id);
    }
}
