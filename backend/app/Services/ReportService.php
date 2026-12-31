<?php

namespace App\Services;

use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PayrollStatus;
use App\Enums\Permission;
use App\Enums\PurchaseOrderStatus;
use App\Enums\SalesOrderStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payslip;
use App\Models\Product;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Builder;

/** One query per report. The screen and the CSV export both read from it. */
class ReportService
{
    private const BILLED = [InvoiceStatus::Issued, InvoiceStatus::PartiallyPaid, InvoiceStatus::Paid];

    public const REPORTS = [
        'employees' => [Permission::ReportsHr, 'Employees', false],
        'attendance' => [Permission::ReportsHr, 'Attendance', true],
        'payroll' => [Permission::ReportsHr, 'Payroll', true],
        'inventory' => [Permission::ReportsInventory, 'Stock value', false],
        'stock-movements' => [Permission::ReportsInventory, 'Stock movements', true],
        'purchases' => [Permission::ReportsInventory, 'Purchases', true],
        'sales' => [Permission::ReportsSales, 'Sales', true],
        'revenue' => [Permission::ReportsFinance, 'Revenue by month', true],
        'expenses' => [Permission::ReportsFinance, 'Expenses by month', true],
    ];

    /** @return array<string, array{string, string}> column => [heading, kind] */
    public function columns(string $report): array
    {
        return match ($report) {
            'employees' => ['code' => ['Code', 'text'], 'name' => ['Name', 'text'], 'department' => ['Department', 'text'], 'designation' => ['Designation', 'text'], 'joining_date' => ['Joined', 'date'], 'status' => ['Status', 'status']],
            'attendance' => ['code' => ['Code', 'text'], 'name' => ['Name', 'text'], 'days_present' => ['Days present', 'number'], 'days_late' => ['Days late', 'number'], 'hours_worked' => ['Hours worked', 'number'], 'overtime_hours' => ['Overtime hours', 'number']],
            'payroll' => ['payroll' => ['Payroll', 'text'], 'period_end' => ['Period end', 'date'], 'name' => ['Employee', 'text'], 'gross' => ['Gross', 'money'], 'deductions' => ['Deductions', 'money'], 'tax' => ['Tax', 'money'], 'net' => ['Net', 'money']],
            'inventory' => ['sku' => ['SKU', 'text'], 'name' => ['Product', 'text'], 'on_hand' => ['On hand', 'quantity'], 'reserved' => ['Reserved', 'quantity'], 'average_cost' => ['Average cost', 'money'], 'value' => ['Value', 'money']],
            'stock-movements' => ['date' => ['Date', 'datetime'], 'sku' => ['SKU', 'text'], 'name' => ['Product', 'text'], 'warehouse' => ['Warehouse', 'text'], 'type' => ['Type', 'status'], 'reference' => ['Reference', 'text'], 'quantity' => ['Quantity', 'quantity'], 'balance' => ['Balance', 'quantity']],
            'purchases' => ['number' => ['Order', 'text'], 'date' => ['Date', 'date'], 'supplier' => ['Supplier', 'text'], 'status' => ['Status', 'status'], 'total' => ['Ordered', 'money'], 'received' => ['Received', 'money'], 'paid' => ['Paid', 'money']],
            'sales' => ['number' => ['Order', 'text'], 'date' => ['Date', 'date'], 'customer' => ['Customer', 'text'], 'status' => ['Status', 'status'], 'net' => ['Before tax', 'money'], 'tax' => ['Tax', 'money'], 'total' => ['Total', 'money']],
            'revenue' => ['month' => ['Month', 'text'], 'invoices' => ['Invoices', 'number'], 'net' => ['Revenue', 'money'], 'tax' => ['Tax', 'money'], 'total' => ['Billed', 'money'], 'collected' => ['Collected', 'money']],
            'expenses' => ['month' => ['Month', 'text'], 'category' => ['Category', 'text'], 'entries' => ['Entries', 'number'], 'amount' => ['Amount', 'money']],
        };
    }

    /** Dates are organization-local. $zone is only needed for the ledger, which stores UTC times. */
    public function query(string $report, string $from, string $to, string $zoneOffset): Builder
    {
        return match ($report) {
            'employees' => Employee::query()->leftJoin('departments', 'departments.id', '=', 'employees.department_id')->leftJoin('designations', 'designations.id', '=', 'employees.designation_id')
                ->selectRaw("employees.employee_code AS code, CONCAT(employees.first_name, ' ', employees.last_name) AS name, departments.name AS department, designations.name AS designation, employees.joining_date, employees.status")
                ->orderBy('employees.employee_code'),
            'attendance' => AttendanceRecord::query()->join('employees', 'employees.id', '=', 'attendance_records.employee_id')->whereBetween('work_date', [$from, $to])
                ->selectRaw("employees.employee_code AS code, CONCAT(employees.first_name, ' ', employees.last_name) AS name, COUNT(*) AS days_present, SUM(late_minutes > 0) AS days_late, ROUND(SUM(worked_minutes) / 60, 1) AS hours_worked, ROUND(SUM(overtime_minutes) / 60, 1) AS overtime_hours")
                ->groupBy('employees.id', 'employees.employee_code', 'employees.first_name', 'employees.last_name')->orderBy('employees.employee_code'),
            'payroll' => Payslip::query()->join('payrolls', 'payrolls.id', '=', 'payslips.payroll_id')->join('employees', 'employees.id', '=', 'payslips.employee_id')
                ->whereIn('payrolls.status', [PayrollStatus::Approved, PayrollStatus::Paid])->whereBetween('payrolls.period_end', [$from, $to])
                ->selectRaw("payrolls.number AS payroll, payrolls.period_end, CONCAT(employees.first_name, ' ', employees.last_name) AS name, payslips.gross_pay AS gross, payslips.total_deductions AS deductions, payslips.tax, payslips.net_pay AS net")
                ->orderByDesc('payrolls.period_end')->orderBy('employees.employee_code'),
            'inventory' => Product::query()->leftJoin('stock_levels', 'stock_levels.product_id', '=', 'products.id')
                ->selectRaw('products.sku, products.name, COALESCE(SUM(stock_levels.on_hand), 0) AS on_hand, COALESCE(SUM(stock_levels.reserved), 0) AS reserved, ROUND(products.average_cost, 2) AS average_cost, ROUND(COALESCE(SUM(stock_levels.on_hand), 0) * products.average_cost, 2) AS value')
                ->groupBy('products.id', 'products.sku', 'products.name', 'products.average_cost')->orderBy('products.sku'),
            'stock-movements' => StockMovement::query()->join('products', 'products.id', '=', 'stock_movements.product_id')->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
                ->whereRaw('stock_movements.created_at >= CONVERT_TZ(?, ?, ?)', ["$from 00:00:00", $zoneOffset, '+00:00'])
                ->whereRaw('stock_movements.created_at <= CONVERT_TZ(?, ?, ?)', ["$to 23:59:59", $zoneOffset, '+00:00'])
                ->selectRaw("DATE_FORMAT(CONVERT_TZ(stock_movements.created_at, '+00:00', ?), '%Y-%m-%d %H:%i') AS date, products.sku, products.name, warehouses.name AS warehouse, stock_movements.type, stock_movements.reference_number AS reference, stock_movements.quantity, stock_movements.balance_after AS balance", [$zoneOffset])
                ->orderByDesc('stock_movements.id'),
            'purchases' => PurchaseOrder::query()->join('suppliers', 'suppliers.id', '=', 'purchase_orders.supplier_id')->whereBetween('order_date', [$from, $to])
                ->whereNotIn('purchase_orders.status', [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Cancelled, PurchaseOrderStatus::Rejected])
                ->selectRaw('purchase_orders.number, purchase_orders.order_date AS date, suppliers.name AS supplier, purchase_orders.status, purchase_orders.total, purchase_orders.received_value AS received, purchase_orders.paid_total AS paid')->orderByDesc('purchase_orders.id'),
            'sales' => SalesOrder::query()->join('customers', 'customers.id', '=', 'sales_orders.customer_id')->whereBetween('order_date', [$from, $to])
                ->whereNotIn('sales_orders.status', [SalesOrderStatus::Draft, SalesOrderStatus::Cancelled])
                ->selectRaw('sales_orders.number, sales_orders.order_date AS date, customers.name AS customer, sales_orders.status, sales_orders.total - sales_orders.tax_total AS net, sales_orders.tax_total AS tax, sales_orders.total')->orderByDesc('sales_orders.id'),
            'revenue' => Invoice::query()->whereIn('status', self::BILLED)->whereBetween('issue_date', [$from, $to])
                ->selectRaw("DATE_FORMAT(issue_date, '%Y-%m') AS month, COUNT(*) AS invoices, SUM(total - tax_total) AS net, SUM(tax_total) AS tax, SUM(total) AS total, SUM(paid_total) AS collected")->groupBy('month')->orderByDesc('month'),
            'expenses' => Expense::query()->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')->whereIn('expenses.status', [ExpenseStatus::Approved, ExpenseStatus::Paid])->whereBetween('expense_date', [$from, $to])
                ->selectRaw("DATE_FORMAT(expense_date, '%Y-%m') AS month, expense_categories.name AS category, COUNT(*) AS entries, SUM(amount) AS amount")->groupBy('month', 'expense_categories.id', 'expense_categories.name')->orderByDesc('month')->orderBy('category'),
        };
    }
}
