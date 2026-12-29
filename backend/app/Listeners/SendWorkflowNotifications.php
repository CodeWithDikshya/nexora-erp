<?php

namespace App\Listeners;

use App\Enums\PayrollStatus;
use App\Enums\Permission;
use App\Enums\PurchaseOrderStatus;
use App\Events\InvoicePaymentReceived;
use App\Events\LeaveRequested;
use App\Events\LeaveReviewed;
use App\Events\PayrollStatusChanged;
use App\Events\PurchaseOrderStatusChanged;
use App\Events\StockBelowReorderLevel;
use App\Models\User;
use App\Notifications\InvoicePaymentNotification;
use App\Notifications\LeaveRequestedNotification;
use App\Notifications\LeaveReviewedNotification;
use App\Notifications\LowStockNotification;
use App\Notifications\OrganizationNotification;
use App\Notifications\PayrollNotification;
use App\Notifications\PurchaseOrderNotification;
use App\Support\Tenant;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

/** Turns workflow events into notifications for the people who need to act or know. */
class SendWorkflowNotifications
{
    public function __construct(private readonly Tenant $tenant) {}

    /** @return array<class-string, string> */
    public function subscribe(Dispatcher $events): array
    {
        return [
            LeaveRequested::class => 'leaveRequested',
            LeaveReviewed::class => 'leaveReviewed',
            StockBelowReorderLevel::class => 'lowStock',
            PurchaseOrderStatusChanged::class => 'purchaseOrder',
            InvoicePaymentReceived::class => 'invoicePayment',
            PayrollStatusChanged::class => 'payroll',
        ];
    }

    public function leaveRequested(LeaveRequested $event): void
    {
        $leave = $event->leaveRequest->loadMissing('employee', 'leaveType');
        $this->send($this->holders(Permission::LeaveManage), LeaveRequestedNotification::class, 'Leave request to review',
            "{$leave->employee->full_name} asked for {$leave->days} day(s) of {$leave->leaveType->name}.", '/leave');
    }

    public function leaveReviewed(LeaveReviewed $event): void
    {
        $leave = $event->leaveRequest->loadMissing('employee.user', 'leaveType');
        if ($user = $leave->employee->user) {
            $this->send(collect([$user]), LeaveReviewedNotification::class, "Leave {$leave->status->value}",
                "Your {$leave->leaveType->name} from {$leave->start_date->format('j M')} to {$leave->end_date->format('j M')} was {$leave->status->value}.", '/leave');
        }
    }

    public function lowStock(StockBelowReorderLevel $event): void
    {
        $product = $event->product;
        $this->send($this->holders(Permission::InventoryManage, includeActor: true), LowStockNotification::class, 'Low stock',
            "{$product->name} ({$product->sku}) is at or below its reorder level.", '/inventory/stock?low_stock=1');
    }

    public function purchaseOrder(PurchaseOrderStatusChanged $event): void
    {
        $order = $event->order;
        $people = $order->status === PurchaseOrderStatus::Submitted
            ? $this->holders(Permission::PurchasesApprove)
            : User::whereKey($order->created_by)->whereKeyNot(Auth::id())->get();
        $status = str_replace('_', ' ', $order->status->value);
        $this->send($people, PurchaseOrderNotification::class, "Purchase order {$status}", "{$order->number} is now {$status}.", "/purchase-orders/{$order->id}");
    }

    public function invoicePayment(InvoicePaymentReceived $event): void
    {
        $payment = $event->payment->loadMissing('invoice');
        $currency = $this->tenant->organization()->currency;
        $this->send($this->holders(Permission::InvoicesManage), InvoicePaymentNotification::class, 'Payment received',
            "{$currency} {$payment->amount} was recorded against {$payment->invoice->number}.", "/invoices/{$payment->invoice_id}");
    }

    public function payroll(PayrollStatusChanged $event): void
    {
        $payroll = $event->payroll;
        if ($payroll->status === PayrollStatus::Submitted) {
            $this->send($this->holders(Permission::PayrollApprove), PayrollNotification::class, 'Payroll to approve', "{$payroll->number} is waiting for approval.", "/payroll/{$payroll->id}");
        }
        if ($payroll->status === PayrollStatus::Approved) {
            $ids = $payroll->payslips()->with('employee')->get()->pluck('employee.user_id')->filter();
            $this->send(User::whereKey($ids)->get(), PayrollNotification::class, 'Payslip ready',
                "Your payslip for {$payroll->period_start->format('j M')} to {$payroll->period_end->format('j M Y')} is ready.", '/my/payslips');
        }
    }

    /** @return Collection<int, User> */
    private function holders(Permission $permission, bool $includeActor = false): Collection
    {
        return User::where('is_active', true)
            ->when(! $includeActor, fn ($q) => $q->whereKeyNot(Auth::id()))
            ->whereHas('memberships', fn ($q) => $q
                ->where('organization_id', $this->tenant->id())->where('is_active', true)
                ->whereHas('roles.permissions', fn ($p) => $p->where('key', $permission->value)))
            ->get();
    }

    /**
     * @param  Collection<int, User>  $users
     * @param  class-string<OrganizationNotification>  $notification
     */
    private function send(Collection $users, string $notification, string $title, string $body, string $link): void
    {
        Notification::send($users, new $notification($this->tenant->id(), $title, $body, $link));
    }
}
