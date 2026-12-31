import {
  BarChart3,
  Boxes,
  Building2,
  CalendarClock,
  CalendarDays,
  ClipboardList,
  Contact,
  CreditCard,
  FileText,
  History,
  LayoutDashboard,
  type LucideIcon,
  Package,
  PackageCheck,
  Receipt,
  ReceiptText,
  Settings,
  ShoppingCart,
  Truck,
  UserCog,
  Users,
  Wallet,
} from 'lucide-react'

export interface NavItem {
  to: string
  label: string
  icon: LucideIcon
  permission?: string
  /** Only for people whose login is linked to an employee record. */
  employee?: boolean
}

export interface NavGroup {
  label: string
  items: NavItem[]
}

export const navigation: NavGroup[] = [
  {
    label: 'Overview',
    items: [
      { to: '/', label: 'Dashboard', icon: LayoutDashboard },
      { to: '/reports', label: 'Reports', icon: BarChart3 },
    ],
  },
  {
    label: 'People',
    items: [
      { to: '/employees', label: 'Employees', icon: Users, permission: 'employees.view' },
      { to: '/attendance', label: 'Attendance', icon: CalendarClock },
      { to: '/leave', label: 'Leave', icon: CalendarDays },
      { to: '/payroll', label: 'Payroll', icon: Wallet, permission: 'payroll.view' },
      { to: '/my/payslips', label: 'My payslips', icon: ReceiptText, employee: true },
    ],
  },
  {
    label: 'Stock and purchasing',
    items: [
      { to: '/inventory/products', label: 'Products', icon: Package, permission: 'inventory.view' },
      { to: '/inventory/stock', label: 'Stock', icon: Boxes, permission: 'inventory.view' },
      { to: '/suppliers', label: 'Suppliers', icon: Truck, permission: 'suppliers.view' },
      { to: '/requisitions', label: 'Requisitions', icon: ClipboardList, permission: 'purchases.view' },
      { to: '/purchase-orders', label: 'Purchase orders', icon: PackageCheck, permission: 'purchases.view' },
    ],
  },
  {
    label: 'Sales and finance',
    items: [
      { to: '/customers', label: 'Customers', icon: Contact, permission: 'customers.view' },
      { to: '/sales-orders', label: 'Sales orders', icon: ShoppingCart, permission: 'sales.view' },
      { to: '/invoices', label: 'Invoices', icon: FileText, permission: 'invoices.view' },
      { to: '/expenses', label: 'Expenses', icon: Receipt, permission: 'expenses.view' },
    ],
  },
  {
    label: 'Administration',
    items: [
      { to: '/users', label: 'Users and roles', icon: UserCog, permission: 'users.manage' },
      { to: '/audit-log', label: 'Audit log', icon: History, permission: 'audit.view' },
      { to: '/settings', label: 'Settings', icon: Settings, permission: 'organization.manage' },
    ],
  },
]

export const platformNavigation: NavGroup = {
  label: 'Platform',
  items: [
    { to: '/platform', label: 'Platform overview', icon: BarChart3 },
    { to: '/platform/organizations', label: 'Organizations', icon: Building2 },
    { to: '/platform/accounts', label: 'Accounts', icon: Users },
    { to: '/platform/plans', label: 'Plans', icon: CreditCard },
  ],
}

/** The menu a person sees: only the groups and pages they can use. */
export function visibleNavigation(
  can: (permission: string) => boolean,
  isEmployee: boolean,
  hasOrganization: boolean,
  isPlatformAdmin: boolean,
): NavGroup[] {
  const groups = hasOrganization
    ? navigation
        .map((group) => ({
          ...group,
          items: group.items.filter(
            (item) => (!item.permission || can(item.permission)) && (!item.employee || isEmployee),
          ),
        }))
        .filter((group) => group.items.length > 0)
    : []
  return isPlatformAdmin ? [...groups, platformNavigation] : groups
}
