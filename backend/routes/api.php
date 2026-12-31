<?php

use App\Http\Controllers\Api\V1 as Api;
use Illuminate\Support\Facades\Route;

/*
| Everything here is served under /api/v1. "can:" names a permission from
| App\Enums\Permission and is checked against the caller's roles in the current
| organization. Routes without one are self-service and only touch own records.
*/

Route::middleware('throttle:login')->group(function () {
    Route::post('auth/login', [Api\AuthController::class, 'login']);
    Route::post('auth/forgot-password', [Api\AuthController::class, 'forgotPassword']);
    Route::post('auth/reset-password', [Api\AuthController::class, 'resetPassword']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::post('auth/logout', [Api\AuthController::class, 'logout']);
    Route::put('auth/password', [Api\AuthController::class, 'changePassword']);
    Route::get('auth/me', [Api\AuthController::class, 'me'])->middleware('organization:optional');

    Route::middleware('platform')->prefix('platform')->controller(Api\PlatformController::class)->group(function () {
        Route::get('overview', 'overview');
        Route::get('organizations', 'organizations');
        Route::post('organizations', 'storeOrganization');
        Route::put('organizations/{organization}', 'updateOrganization');
        Route::get('accounts', 'accounts');
        Route::put('accounts/{user}', 'updateAccount');
        Route::get('plans', 'plans');
        Route::post('plans', 'storePlan');
        Route::put('plans/{plan}', 'updatePlan');
    });

    Route::middleware('organization')->group(function () {
        /** Read with one permission, change with another. */
        $reference = function (string $uri, string $controller, ?string $view, string $manage): void {
            Route::get($uri, [$controller, 'index'])->middleware($view ? "can:$view" : []);
            Route::get("$uri/{id}", [$controller, 'show'])->whereNumber('id')->middleware($view ? "can:$view" : []);
            Route::post($uri, [$controller, 'store'])->middleware("can:$manage");
            Route::put("$uri/{id}", [$controller, 'update'])->whereNumber('id')->middleware("can:$manage");
            Route::delete("$uri/{id}", [$controller, 'destroy'])->whereNumber('id')->middleware("can:$manage");
        };

        // Across modules
        Route::controller(Api\InsightController::class)->group(function () {
            Route::get('dashboard', 'dashboard');
            Route::get('search', 'search');
            Route::get('reports', 'reports');
            Route::get('reports/{report}', 'report');
            Route::get('reports/{report}/export', 'exportReport');
            Route::get('audit-logs', 'auditLogs')->middleware('can:audit.view');
        });
        Route::get('notifications', [Api\NotificationController::class, 'index']);
        Route::post('notifications/read-all', [Api\NotificationController::class, 'readAll']);
        Route::post('notifications/{id}/read', [Api\NotificationController::class, 'read']);

        // Administration
        Route::middleware('can:users.manage')->controller(Api\UserController::class)->group(function () {
            Route::get('roles', 'roles');
            Route::get('users', 'index');
            Route::post('users', 'store');
            Route::put('users/{member}', 'update')->whereNumber('member');
        });
        Route::controller(Api\SettingsController::class)->group(function () {
            Route::get('settings/organization', 'show')->middleware('can:organization.manage');
            Route::put('settings/organization', 'update')->middleware('can:organization.manage');
            Route::get('settings/work-schedule', 'schedule');
            Route::put('settings/work-schedule', 'updateSchedule')->middleware('can:organization.manage');
        });
        $reference('departments', Api\DepartmentController::class, 'employees.view', 'organization.manage');
        $reference('designations', Api\DesignationController::class, 'employees.view', 'organization.manage');
        $reference('holidays', Api\HolidayController::class, null, 'leave.manage');
        $reference('leave-types', Api\LeaveTypeController::class, null, 'leave.manage');
        $reference('tax-rates', Api\TaxRateController::class, null, 'organization.manage');

        // People
        Route::get('me/employee', [Api\EmployeeController::class, 'self']);
        Route::prefix('employees')->controller(Api\EmployeeController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:employees.view');
            Route::post('/', 'store')->middleware('can:employees.manage');
            Route::get('{employee}', 'show')->middleware('can:employees.view');
            Route::put('{employee}', 'update')->middleware('can:employees.manage');
            Route::put('{employee}/status', 'changeStatus')->middleware('can:employees.manage');
            Route::get('{employee}/salary', 'salary')->middleware('can:salaries.manage');
            Route::post('{employee}/salary', 'setSalary')->middleware('can:salaries.manage');
            Route::post('{employee}/documents', 'uploadDocument')->middleware('can:employees.manage');
            Route::get('{employee}/documents/{document}', 'downloadDocument')->whereNumber('document')->middleware('can:employees.view');
            Route::delete('{employee}/documents/{document}', 'deleteDocument')->whereNumber('document')->middleware('can:employees.manage');
        });
        Route::get('employees/{employee}/leave-balances', [Api\LeaveController::class, 'employeeBalances'])->middleware('can:leave.manage');

        Route::prefix('attendance')->controller(Api\AttendanceController::class)->group(function () {
            Route::get('status', 'status');
            Route::post('check-in', 'checkIn');
            Route::post('check-out', 'checkOut');
            Route::get('mine', 'mine');
            Route::get('/', 'index')->middleware('can:attendance.manage');
            Route::get('daily', 'daily')->middleware('can:attendance.manage');
            Route::post('corrections', 'correct')->middleware('can:attendance.manage');
        });

        Route::prefix('leave')->controller(Api\LeaveController::class)->group(function () {
            Route::get('balances', 'balances');
            Route::get('mine', 'mine');
            Route::post('requests', 'store');
            Route::post('requests/{leaveRequest}/cancel', 'cancel');
            Route::get('requests', 'index')->middleware('can:leave.manage');
            Route::post('requests/{leaveRequest}/review', 'review')->middleware('can:leave.manage');
        });

        // Payroll
        $reference('salary-components', Api\SalaryComponentController::class, 'salaries.manage', 'salaries.manage');
        $reference('payroll-rules', Api\PayrollRuleSetController::class, 'payroll.view', 'payroll.prepare');
        Route::get('payslips/mine', [Api\PayrollController::class, 'mine']);
        Route::get('payslips/{payslip}', [Api\PayrollController::class, 'payslip'])->whereNumber('payslip');
        Route::get('payslips/{payslip}/pdf', [Api\PayrollController::class, 'payslipPdf'])->whereNumber('payslip');
        Route::prefix('payrolls')->controller(Api\PayrollController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:payroll.view');
            Route::post('/', 'store')->middleware('can:payroll.prepare');
            Route::get('{payroll}', 'show')->middleware('can:payroll.view');
            Route::get('{payroll}/payslips', 'payslips')->middleware('can:salaries.manage');
            Route::post('{payroll}/recalculate', 'recalculate')->middleware('can:payroll.prepare');
            Route::post('{payroll}/submit', 'submit')->middleware('can:payroll.prepare');
            Route::post('{payroll}/send-back', 'sendBack')->middleware('can:payroll.approve');
            Route::post('{payroll}/approve', 'approve')->middleware('can:payroll.approve');
            Route::post('{payroll}/mark-paid', 'markPaid')->middleware('can:payroll.approve');
        });

        // Inventory
        $reference('product-categories', Api\ProductCategoryController::class, 'inventory.view', 'inventory.manage');
        $reference('warehouses', Api\WarehouseController::class, 'inventory.view', 'inventory.manage');
        Route::prefix('products')->controller(Api\ProductController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:inventory.view');
            Route::post('/', 'store')->middleware('can:inventory.manage');
            Route::get('{product}', 'show')->middleware('can:inventory.view');
            Route::put('{product}', 'update')->middleware('can:inventory.manage');
            Route::delete('{product}', 'destroy')->middleware('can:inventory.manage');
            Route::get('{product}/image', 'image')->middleware('can:inventory.view');
            Route::post('{product}/image', 'uploadImage')->middleware('can:inventory.manage');
        });
        Route::prefix('stock')->controller(Api\StockController::class)->group(function () {
            Route::get('movements', 'movements')->middleware('can:inventory.view');
            Route::get('transfers', 'transfers')->middleware('can:inventory.view');
            Route::post('transfers', 'transfer')->middleware('can:inventory.manage');
            Route::post('adjustments', 'adjust')->middleware('can:inventory.manage');
        });

        // Purchasing
        $reference('suppliers', Api\SupplierController::class, 'suppliers.view', 'suppliers.manage');
        Route::prefix('purchase-requisitions')->controller(Api\PurchaseRequisitionController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:purchases.view');
            Route::post('/', 'store')->middleware('can:purchases.create');
            Route::get('{requisition}', 'show')->middleware('can:purchases.view');
            Route::post('{requisition}/review', 'review')->middleware('can:purchases.approve');
        });
        Route::prefix('purchase-orders')->controller(Api\PurchaseOrderController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:purchases.view');
            Route::post('/', 'store')->middleware('can:purchases.create');
            Route::get('{order}', 'show')->middleware('can:purchases.view');
            Route::put('{order}', 'update')->middleware('can:purchases.create');
            Route::post('{order}/submit', 'submit')->middleware('can:purchases.create');
            Route::post('{order}/approve', 'approve')->middleware('can:purchases.approve');
            Route::post('{order}/reject', 'reject')->middleware('can:purchases.approve');
            Route::post('{order}/cancel', 'cancel')->middleware('can:purchases.create');
            Route::post('{order}/receipts', 'receive')->middleware('can:purchases.receive');
            Route::post('{order}/payments', 'pay')->middleware('can:purchases.pay');
        });

        // Sales
        $reference('customers', Api\CustomerController::class, 'customers.view', 'customers.manage');
        Route::get('customers/{id}/summary', [Api\CustomerController::class, 'summary'])->whereNumber('id')->middleware('can:customers.view');
        Route::prefix('sales-orders')->controller(Api\SalesOrderController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:sales.view');
            Route::post('/', 'store')->middleware('can:sales.manage');
            Route::get('{order}', 'show')->middleware('can:sales.view');
            Route::put('{order}', 'update')->middleware('can:sales.manage');
            Route::post('{order}/confirm', 'confirm')->middleware('can:sales.manage');
            Route::post('{order}/cancel', 'cancel')->middleware('can:sales.manage');
            Route::post('{order}/deliveries', 'deliver')->middleware('can:sales.deliver');
            Route::post('{order}/invoice', 'invoice')->middleware('can:invoices.manage');
        });
        Route::prefix('invoices')->controller(Api\InvoiceController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:invoices.view');
            Route::post('/', 'store')->middleware('can:invoices.manage');
            Route::post('preview', 'preview')->middleware('can:invoices.manage');
            Route::get('{invoice}', 'show')->middleware('can:invoices.view');
            Route::put('{invoice}', 'update')->middleware('can:invoices.manage');
            Route::post('{invoice}/issue', 'issue')->middleware('can:invoices.manage');
            Route::post('{invoice}/void', 'void')->middleware('can:invoices.manage');
            Route::post('{invoice}/payments', 'pay')->middleware('can:invoices.manage');
            Route::get('{invoice}/pdf', 'pdf')->middleware('can:invoices.view');
        });

        // Expenses
        $reference('expense-categories', Api\ExpenseCategoryController::class, 'expenses.view', 'expenses.create');
        Route::prefix('expenses')->controller(Api\ExpenseController::class)->group(function () {
            Route::get('/', 'index')->middleware('can:expenses.view');
            Route::post('/', 'store')->middleware('can:expenses.create');
            Route::get('{expense}', 'show')->middleware('can:expenses.view');
            Route::put('{expense}', 'update')->middleware('can:expenses.create');
            Route::post('{expense}/review', 'review')->middleware('can:expenses.approve');
            Route::post('{expense}/payments', 'pay')->middleware('can:expenses.pay');
            Route::get('{expense}/attachment', 'attachment')->middleware('can:expenses.view');
        });
    });
});
