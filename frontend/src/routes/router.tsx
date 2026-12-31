import { type ComponentType, lazy, Suspense } from 'react'
import { createBrowserRouter, type RouteObject } from 'react-router'
import { AppLayout } from '@/components/layout/app-layout'
import { EmptyState, ErrorState } from '@/components/shared/states'
import { RequireOrganization, RequirePermission, RequirePlatformAdmin, RequireSession } from './guards'

/** Each module is its own download, fetched the first time someone opens it. */
function page<M extends Record<string, unknown>>(load: () => Promise<M>, name: keyof M) {
  const Page = lazy(async () => ({ default: (await load())[name] as ComponentType }))
  return <Page />
}

type Crumb = [string, string?]
const route = (path: string, element: React.ReactNode, ...crumbs: Crumb[]): RouteObject => ({
  path,
  element,
  handle: { crumbs },
})
const allow = (permission: string, ...children: RouteObject[]): RouteObject => ({
  element: <RequirePermission permission={permission} />,
  children,
})

const auth = () => import('@/features/auth/pages')
const dashboard = () => import('@/features/dashboard/dashboard-page')
const employees = () => import('@/features/employees/pages')
const attendance = () => import('@/features/attendance/attendance-page')
const leaves = () => import('@/features/leaves/leave-page')
const payroll = () => import('@/features/payroll/pages')
const inventory = () => import('@/features/inventory/pages')
const purchasing = () => import('@/features/procurement/pages')
const sales = () => import('@/features/sales/pages')
const parties = () => import('@/features/parties/pages')
const invoices = () => import('@/features/invoices/pages')
const expenses = () => import('@/features/expenses/expenses-page')
const reports = () => import('@/features/reports/reports-page')
const admin = () => import('@/features/settings/pages')
const platform = () => import('@/features/platform/pages')

export const router = createBrowserRouter([
  { path: '/login', element: <Suspense>{page(auth, 'LoginPage')}</Suspense> },
  { path: '/forgot-password', element: <Suspense>{page(auth, 'ForgotPasswordPage')}</Suspense> },
  { path: '/reset-password', element: <Suspense>{page(auth, 'ResetPasswordPage')}</Suspense> },
  {
    element: <RequireSession />,
    errorElement: <ErrorState error={null} retry={() => location.reload()} />,
    children: [
      {
        element: <AppLayout />,
        children: [
          route('/my/password', page(admin, 'PasswordPage'), ['Change password']),
          {
            element: <RequireOrganization />,
            children: [
              route('/', page(dashboard, 'DashboardPage'), ['Dashboard']),
              route('/reports', page(reports, 'ReportsPage'), ['Reports']),
              route('/attendance', page(attendance, 'AttendancePage'), ['Attendance']),
              route('/leave', page(leaves, 'LeavePage'), ['Leave']),
              route('/my/profile', page(employees, 'MyProfilePage'), ['My profile']),
              route('/my/payslips', page(payroll, 'MyPayslipsPage'), ['My payslips']),
              route('/payslips/:id', page(payroll, 'PayslipPage'), ['Payslip']),
              allow(
                'employees.view',
                route('/employees', page(employees, 'EmployeesPage'), ['Employees']),
                route(
                  '/employees/:id',
                  page(employees, 'EmployeePage'),
                  ['Employees', '/employees'],
                  ['Employee'],
                ),
              ),
              allow(
                'payroll.view',
                route('/payroll', page(payroll, 'PayrollsPage'), ['Payroll']),
                route('/payroll/:id', page(payroll, 'PayrollPage'), ['Payroll', '/payroll'], ['Payroll run']),
              ),
              allow(
                'inventory.view',
                route('/inventory/products', page(inventory, 'ProductsPage'), ['Products']),
                route(
                  '/inventory/products/:id',
                  page(inventory, 'ProductPage'),
                  ['Products', '/inventory/products'],
                  ['Product'],
                ),
                route('/inventory/stock', page(inventory, 'StockPage'), ['Stock']),
              ),
              allow('suppliers.view', route('/suppliers', page(parties, 'SuppliersPage'), ['Suppliers'])),
              allow(
                'purchases.view',
                route('/requisitions', page(purchasing, 'RequisitionsPage'), ['Requisitions']),
                route('/purchase-orders', page(purchasing, 'PurchaseOrdersPage'), ['Purchase orders']),
                route(
                  '/purchase-orders/new',
                  page(purchasing, 'PurchaseOrderFormPage'),
                  ['Purchase orders', '/purchase-orders'],
                  ['New order'],
                ),
                route(
                  '/purchase-orders/:id',
                  page(purchasing, 'PurchaseOrderPage'),
                  ['Purchase orders', '/purchase-orders'],
                  ['Purchase order'],
                ),
                route(
                  '/purchase-orders/:id/edit',
                  page(purchasing, 'PurchaseOrderFormPage'),
                  ['Purchase orders', '/purchase-orders'],
                  ['Edit order'],
                ),
              ),
              allow(
                'customers.view',
                route('/customers', page(parties, 'CustomersPage'), ['Customers']),
                route(
                  '/customers/:id',
                  page(parties, 'CustomerPage'),
                  ['Customers', '/customers'],
                  ['Customer'],
                ),
              ),
              allow(
                'sales.view',
                route('/sales-orders', page(sales, 'SalesOrdersPage'), ['Sales orders']),
                route(
                  '/sales-orders/new',
                  page(sales, 'SalesOrderFormPage'),
                  ['Sales orders', '/sales-orders'],
                  ['New order'],
                ),
                route(
                  '/sales-orders/:id',
                  page(sales, 'SalesOrderPage'),
                  ['Sales orders', '/sales-orders'],
                  ['Sales order'],
                ),
                route(
                  '/sales-orders/:id/edit',
                  page(sales, 'SalesOrderFormPage'),
                  ['Sales orders', '/sales-orders'],
                  ['Edit order'],
                ),
              ),
              allow(
                'invoices.view',
                route('/invoices', page(invoices, 'InvoicesPage'), ['Invoices']),
                route(
                  '/invoices/new',
                  page(invoices, 'InvoiceFormPage'),
                  ['Invoices', '/invoices'],
                  ['New invoice'],
                ),
                route('/invoices/:id', page(invoices, 'InvoicePage'), ['Invoices', '/invoices'], ['Invoice']),
                route(
                  '/invoices/:id/edit',
                  page(invoices, 'InvoiceFormPage'),
                  ['Invoices', '/invoices'],
                  ['Edit invoice'],
                ),
              ),
              allow('expenses.view', route('/expenses', page(expenses, 'ExpensesPage'), ['Expenses'])),
              allow('users.manage', route('/users', page(admin, 'UsersPage'), ['Users and roles'])),
              allow('audit.view', route('/audit-log', page(admin, 'AuditLogPage'), ['Audit log'])),
              allow('organization.manage', route('/settings', page(admin, 'SettingsPage'), ['Settings'])),
            ],
          },
          {
            element: <RequirePlatformAdmin />,
            children: [
              route('/platform', page(platform, 'PlatformPage'), ['Platform overview']),
              route(
                '/platform/organizations',
                page(platform, 'OrganizationsPage'),
                ['Platform', '/platform'],
                ['Organizations'],
              ),
              route(
                '/platform/accounts',
                page(platform, 'AccountsPage'),
                ['Platform', '/platform'],
                ['Accounts'],
              ),
              route('/platform/plans', page(platform, 'PlansPage'), ['Platform', '/platform'], ['Plans']),
            ],
          },
          {
            path: '*',
            element: (
              <EmptyState title="This page does not exist">
                Check the address, or choose a page from the menu.
              </EmptyState>
            ),
          },
        ],
      },
    ],
  },
])
