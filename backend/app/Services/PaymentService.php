<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PurchaseOrderStatus;
use App\Events\InvoicePaymentReceived;
use App\Exceptions\BusinessRuleException;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\Money;
use App\Support\Status;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/** Records money in and out. The balance is always recalculated here, never trusted from the client. */
class PaymentService
{
    public function __construct(private readonly NumberGenerator $numbers, private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function receive(Invoice $invoice, array $data, User $user): Payment
    {
        return $this->record($invoice, 'invoice_id', 'in', $data, $user, function (Invoice $invoice) {
            Status::require($invoice, 'record a payment', InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid);

            return $invoice->total;
        }, function (Invoice $invoice, string $paid, Payment $payment) {
            $invoice->update(['paid_total' => $paid, 'status' => Money::of($paid)->isEqualTo($invoice->total) ? InvoiceStatus::Paid : InvoiceStatus::PartiallyPaid]);
            InvoicePaymentReceived::dispatch($payment);
        });
    }

    /** @param array<string, mixed> $data */
    public function paySupplier(PurchaseOrder $order, array $data, User $user): Payment
    {
        return $this->record($order, 'purchase_order_id', 'out', $data, $user, function (PurchaseOrder $order) {
            Status::require($order, 'pay the supplier', PurchaseOrderStatus::PartiallyReceived, PurchaseOrderStatus::Received);

            return $order->received_value; // only pay for what has arrived
        }, fn (PurchaseOrder $order, string $paid) => $order->update(['paid_total' => $paid]));
    }

    /** @param array<string, mixed> $data */
    public function payExpense(Expense $expense, array $data, User $user): Payment
    {
        return $this->record($expense, 'expense_id', 'out', $data, $user, function (Expense $expense) {
            Status::require($expense, 'pay this expense', ExpenseStatus::Approved);

            return $expense->amount;
        }, fn (Expense $expense, string $paid) => $expense->update([
            'paid_total' => $paid, 'status' => Money::of($paid)->isEqualTo($expense->amount) ? ExpenseStatus::Paid : ExpenseStatus::Approved,
        ]));
    }

    /** @param array<string, mixed> $data */
    private function record(Model $target, string $column, string $direction, array $data, User $user, callable $payable, callable $apply): Payment
    {
        return DB::transaction(function () use ($target, $column, $direction, $data, $user, $payable, $apply) {
            $target = $target->newQuery()->lockForUpdate()->findOrFail($target->getKey());
            if ($existing = Payment::firstWhere('request_key', $data['request_key'])) {
                return $existing; // the same form was sent twice
            }

            $balance = Money::of($payable($target))->minus($target->getAttribute('paid_total'));
            if (Money::of($data['amount'])->isGreaterThan($balance)) {
                throw new BusinessRuleException("The payment is larger than the outstanding balance of {$balance}.", 'overpayment', 422);
            }

            $payment = Payment::create([...$data, $column => $target->getKey(), 'direction' => $direction, 'number' => $this->numbers->document('PAY'), 'created_by' => $user->id]);
            $apply($target, Money::round(Money::of($target->getAttribute('paid_total'))->plus($data['amount'])), $payment);
            $this->audit->record('payment.recorded', $payment, ['amount' => $payment->amount, 'for' => $target->getAttribute('number')]);

            return $payment;
        });
    }
}
