<?php

namespace App\Enums;

use App\Enums\Permission as P;

enum RoleKey: string
{
    case OrganizationAdmin = 'organization_admin';
    case HrManager = 'hr_manager';
    case InventoryManager = 'inventory_manager';
    case Accountant = 'accountant';
    case SalesManager = 'sales_manager';
    case Employee = 'employee';

    public function label(): string
    {
        return match ($this) {
            self::OrganizationAdmin => 'Organization Admin',
            self::HrManager => 'HR Manager',
            self::InventoryManager => 'Inventory Manager',
            self::Accountant => 'Accountant',
            self::SalesManager => 'Sales Manager',
            self::Employee => 'Employee',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::OrganizationAdmin => 'Full access to the organization, including approvals',
            self::HrManager => 'Employees, attendance, leave and payroll preparation',
            self::InventoryManager => 'Products, stock, suppliers and purchase orders',
            self::Accountant => 'Invoices, payments, expenses and financial reports',
            self::SalesManager => 'Customers, sales orders and sales reports',
            self::Employee => 'Own profile, attendance, leave and payslips',
        };
    }

    /** @return list<P> */
    public function permissions(): array
    {
        return match ($this) {
            self::OrganizationAdmin => P::cases(),
            self::HrManager => [P::EmployeesView, P::EmployeesManage, P::SalariesManage, P::AttendanceManage, P::LeaveManage, P::PayrollView, P::PayrollPrepare, P::ReportsHr],
            self::InventoryManager => [P::InventoryView, P::InventoryManage, P::SuppliersView, P::SuppliersManage, P::PurchasesView, P::PurchasesCreate, P::PurchasesReceive, P::CustomersView, P::SalesView, P::SalesDeliver, P::ReportsInventory],
            self::Accountant => [P::InventoryView, P::SuppliersView, P::PurchasesView, P::PurchasesPay, P::CustomersView, P::SalesView, P::InvoicesView, P::InvoicesManage, P::ExpensesView, P::ExpensesCreate, P::ExpensesPay, P::PayrollView, P::ReportsFinance],
            self::SalesManager => [P::InventoryView, P::CustomersView, P::CustomersManage, P::SalesView, P::SalesManage, P::InvoicesView, P::ReportsSales],
            self::Employee => [],
        };
    }
}
