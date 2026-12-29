<?php

namespace App\Services;

use App\Enums\EmployeeStatus;
use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\LeaveStatus;
use App\Enums\Permission;
use App\Enums\PurchaseOrderStatus;
use App\Models\AttendanceRecord;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\LeaveRequest;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Support\Money;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Figures for the dashboard. Each block is only calculated for people allowed to see it. */
class DashboardService
{
    public function __construct(private readonly Tenant $tenant) {}

    /** @return array<string, mixed> */
    public function build(string $from, string $to): array
    {
        $can = fn (Permission $p) => $this->tenant->can($p);
        $data = ['from' => $from, 'to' => $to, 'currency' => $this->tenant->organization()->currency];

        if ($can(Permission::EmployeesView)) {
            $data['employees'] = Employee::where('status', '!=', EmployeeStatus::Left)->count();
        }
        if ($can(Permission::AttendanceManage)) {
            $data['attendance'] = $this->attendance();
        }
        if ($can(Permission::InventoryView)) {
            $data['products'] = Product::where('is_active', true)->count();
            $low = self::lowStock();
            $data['low_stock_count'] = DB::query()->fromSub($low->toBase(), 'low')->count();
            $data['low_stock'] = $low->orderBy('products.name')->limit(6)->get()
                ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'unit' => $p->unit, 'on_hand' => $p->on_hand, 'reorder_level' => $p->reorder_level]);
        }
        if ($can(Permission::CustomersView)) {
            $data['customers'] = Customer::where('is_active', true)->count();
        }
        if ($can(Permission::SuppliersView)) {
            $data['suppliers'] = Supplier::where('is_active', true)->count();
        }
        if ($can(Permission::PurchasesView)) {
            $data['pending_purchase_orders'] = PurchaseOrder::whereIn('status', [PurchaseOrderStatus::Submitted, PurchaseOrderStatus::Approved, PurchaseOrderStatus::PartiallyReceived])->count();
        }
        if ($can(Permission::InvoicesView) && $can(Permission::ExpensesView)) {
            $data += $this->finance($from, $to);
        }

        return $data;
    }

    /** Products whose stock across all warehouses is at or below their reorder level. */
    public static function lowStock(): Builder
    {
        return Product::query()->where('products.is_active', true)->where('products.reorder_level', '>', 0)
            ->leftJoin('stock_levels', 'stock_levels.product_id', '=', 'products.id')
            ->groupBy('products.id', 'products.name', 'products.sku', 'products.unit', 'products.reorder_level')
            ->select('products.id', 'products.name', 'products.sku', 'products.unit', 'products.reorder_level')
            ->selectRaw('COALESCE(SUM(stock_levels.on_hand), 0) AS on_hand')
            ->havingRaw('COALESCE(SUM(stock_levels.on_hand), 0) <= products.reorder_level');
    }

    /** @return array<string, mixed> */
    private function finance(string $from, string $to): array
    {
        $billed = [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid];
        $approved = [ExpenseStatus::Approved, ExpenseStatus::Paid];

        $revenue = Invoice::whereIn('status', $billed)->whereBetween('issue_date', [$from, $to])
            ->selectRaw("DATE_FORMAT(issue_date, '%Y-%m') AS month, SUM(total - tax_total) AS amount")->groupBy('month')->pluck('amount', 'month');
        $expenses = Expense::whereIn('status', $approved)->whereBetween('expense_date', [$from, $to])
            ->selectRaw("DATE_FORMAT(expense_date, '%Y-%m') AS month, SUM(amount) AS amount")->groupBy('month')->pluck('amount', 'month');

        $trend = [];
        for ($month = CarbonImmutable::parse($from)->startOfMonth(); $month->lte(CarbonImmutable::parse($to)); $month = $month->addMonth()) {
            $key = $month->format('Y-m');
            $trend[] = ['month' => $key, 'revenue' => Money::round($revenue[$key] ?? 0), 'expenses' => Money::round($expenses[$key] ?? 0)];
        }

        $open = Invoice::whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid]);

        return [
            'revenue' => Money::sum($revenue),
            'expenses' => Money::sum($expenses),
            'receivables' => Money::round((string) (clone $open)->sum(DB::raw('total - paid_total'))),
            'overdue' => Money::round((string) (clone $open)->whereDate('due_date', '<', $this->tenant->today())->sum(DB::raw('total - paid_total'))),
            'trend' => $trend,
            'transactions' => Payment::with('invoice.customer', 'purchaseOrder.supplier', 'expense')->latest('paid_on')->latest('id')->limit(7)->get()->map(fn (Payment $p) => [
                'id' => $p->id, 'number' => $p->number, 'direction' => $p->direction, 'amount' => $p->amount, 'paid_on' => $p->paid_on->toDateString(),
                'for' => $p->invoice?->customer->name ?? $p->purchaseOrder?->supplier->name ?? $p->expense?->description,
                'document' => $p->invoice?->number ?? $p->purchaseOrder?->number ?? $p->expense?->number,
            ]),
        ];
    }

    /** @return array<string, int> */
    private function attendance(): array
    {
        $today = $this->tenant->today();
        $staff = Employee::where('status', EmployeeStatus::Active)->count();
        $row = AttendanceRecord::whereDate('work_date', $today)->selectRaw('COUNT(*) AS present, COALESCE(SUM(late_minutes > 0), 0) AS late')->first();
        $leave = LeaveRequest::where('status', LeaveStatus::Approved)->whereDate('start_date', '<=', $today)->whereDate('end_date', '>=', $today)->count();

        return ['staff' => $staff, 'present' => (int) $row->present, 'late' => (int) $row->late, 'on_leave' => $leave, 'not_in' => max(0, $staff - (int) $row->present - $leave)];
    }
}
