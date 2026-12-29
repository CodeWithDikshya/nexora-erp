<?php

namespace App\Enums;

/** Every action the API can authorize. Code checks these, never role names. */
enum Permission: string
{
    case OrganizationManage = 'organization.manage';
    case UsersManage = 'users.manage';
    case AuditView = 'audit.view';
    case EmployeesView = 'employees.view';
    case EmployeesManage = 'employees.manage';
    case SalariesManage = 'salaries.manage';
    case AttendanceManage = 'attendance.manage';
    case LeaveManage = 'leave.manage';
    case PayrollView = 'payroll.view';
    case PayrollPrepare = 'payroll.prepare';
    case PayrollApprove = 'payroll.approve';
    case InventoryView = 'inventory.view';
    case InventoryManage = 'inventory.manage';
    case SuppliersView = 'suppliers.view';
    case SuppliersManage = 'suppliers.manage';
    case PurchasesView = 'purchases.view';
    case PurchasesCreate = 'purchases.create';
    case PurchasesApprove = 'purchases.approve';
    case PurchasesReceive = 'purchases.receive';
    case PurchasesPay = 'purchases.pay';
    case CustomersView = 'customers.view';
    case CustomersManage = 'customers.manage';
    case SalesView = 'sales.view';
    case SalesManage = 'sales.manage';
    case SalesDeliver = 'sales.deliver';
    case InvoicesView = 'invoices.view';
    case InvoicesManage = 'invoices.manage';
    case ExpensesView = 'expenses.view';
    case ExpensesCreate = 'expenses.create';
    case ExpensesApprove = 'expenses.approve';
    case ExpensesPay = 'expenses.pay';
    case ReportsHr = 'reports.hr';
    case ReportsInventory = 'reports.inventory';
    case ReportsSales = 'reports.sales';
    case ReportsFinance = 'reports.finance';
}
