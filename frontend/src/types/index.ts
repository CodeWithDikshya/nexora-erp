/** Money and quantities arrive as decimal strings and stay strings, so no cent is lost to rounding. */
export type Decimal = string

export interface Page<T> {
  data: T[]
  meta: { current_page: number; last_page: number; per_page: number; total: number }
}

export interface Named {
  id: number
  name: string
}

export interface Me {
  user: { id: number; name: string; email: string; is_platform_admin: boolean }
  organizations: Named[]
  organization: {
    id: number
    name: string
    currency: string
    timezone: string
    today: string
    roles: string[]
    permissions: string[]
    employee: { id: number; name: string; employee_code: string } | null
  } | null
}

export interface Employee {
  id: number
  employee_code: string
  first_name: string
  last_name: string
  full_name: string
  email: string | null
  phone: string | null
  date_of_birth: string | null
  gender: string | null
  address: string | null
  emergency_contact_name: string | null
  emergency_contact_phone: string | null
  department_id: number | null
  designation_id: number | null
  department?: Named | null
  designation?: Named | null
  joining_date: string
  left_on: string | null
  status: string
  user_id: number | null
  documents?: { id: number; name: string; mime_type: string; size: number; created_at: string }[]
}

export interface SalaryStructure {
  id: number
  basic_salary: Decimal
  effective_from: string
  items: {
    id: number
    salary_component_id: number
    name: string
    type: string
    calculation: string
    value: Decimal
  }[]
}

export interface Attendance {
  id: number
  work_date: string
  check_in_at: string
  check_out_at: string | null
  late_minutes: number
  worked_minutes: number
  overtime_minutes: number
  note: string | null
  corrected: boolean
  employee?: Named
}

export interface LeaveRequest {
  id: number
  start_date: string
  end_date: string
  days: Decimal
  reason: string
  status: string
  review_note: string | null
  employee?: Named
  leave_type?: Named
  reviewed_by?: string | null
}

export interface Payroll {
  id: number
  number: string
  period_start: string
  period_end: string
  status: string
  employee_count: number
  gross_total: Decimal
  deduction_total: Decimal
  tax_total: Decimal
  net_total: Decimal
  created_by?: string | null
  approved_by?: string | null
  approved_at: string | null
  paid_at: string | null
  rule_set?: string
}

export interface Payslip {
  id: number
  payroll_id: number
  basic_salary: Decimal
  gross_pay: Decimal
  total_deductions: Decimal
  tax: Decimal
  net_pay: Decimal
  calculation: {
    working_days: number
    paid_days: number
    unpaid_days: number
    overtime_minutes: number
    monthly_taxable: Decimal
    annual_taxable: Decimal
    annual_tax: Decimal
    rule_set: { name: string; effective_from: string }
    tax_bands: { from: Decimal; to: Decimal | null; rate: string; taxed: Decimal; tax: Decimal }[]
  }
  employee?: Named & { employee_code: string }
  items?: { id: number; type: 'earning' | 'deduction' | 'tax'; name: string; amount: Decimal }[]
  payroll?: { number: string; period_start: string; period_end: string; status: string }
}

export interface Product {
  id: number
  sku: string
  name: string
  description: string | null
  unit: string
  product_category_id: number | null
  tax_rate_id: number | null
  purchase_price: Decimal
  selling_price: Decimal
  average_cost: Decimal
  reorder_level: Decimal
  is_active: boolean
  has_image: boolean
  category?: Named | null
  tax_rate?: (Named & { rate: Decimal }) | null
  on_hand?: Decimal
  reserved?: Decimal
  stock_levels?: { warehouse_id: number; warehouse: string; on_hand: Decimal; reserved: Decimal }[]
}

export interface DocumentLine {
  id: number
  product_id: number | null
  description: string
  sku: string | null
  unit: string | null
  quantity: Decimal
  unit_price: Decimal
  discount_percent: Decimal
  tax_percent: Decimal
  discount_amount: Decimal
  tax_amount: Decimal
  line_total: Decimal
  received_quantity?: Decimal
  delivered_quantity?: Decimal
}

export interface Payment {
  id: number
  number: string
  amount: Decimal
  method: string
  reference: string | null
  paid_on: string
  created_by?: string | null
}

export interface Movement {
  id: number
  number: string
  note: string | null
  created_at: string
  created_by: string | null
  items: { description: string; quantity: Decimal }[]
}

interface DocumentTotals {
  subtotal: Decimal
  discount_total: Decimal
  tax_total: Decimal
  total: Decimal
}

export interface PurchaseOrder extends DocumentTotals {
  id: number
  number: string
  status: string
  order_date: string
  expected_date: string | null
  received_value: Decimal
  paid_total: Decimal
  notes: string | null
  supplier_id: number
  warehouse_id: number
  supplier?: Named
  warehouse?: Named
  items?: DocumentLine[]
  receipts?: Movement[]
  payments?: Payment[]
  created_by?: string | null
  approved_by?: string | null
}

export interface SalesOrder extends DocumentTotals {
  id: number
  number: string
  status: string
  order_date: string
  notes: string | null
  customer_id: number
  warehouse_id: number
  customer?: Named
  warehouse?: Named
  items?: DocumentLine[]
  deliveries?: Movement[]
  invoices?: { id: number; number: string | null; status: string; total: Decimal; paid_total: Decimal }[]
  created_by?: string | null
}

export interface Invoice extends DocumentTotals {
  id: number
  number: string | null
  status: string
  issue_date: string | null
  due_date: string | null
  paid_total: Decimal
  balance: Decimal
  is_overdue: boolean
  notes: string | null
  void_reason: string | null
  customer_id: number
  sales_order_id: number | null
  customer?: Named & {
    email: string | null
    phone: string | null
    address: string | null
    tax_number: string | null
  }
  sales_order?: { id: number; number: string } | null
  items?: DocumentLine[]
  payments?: Payment[]
  created_by?: string | null
}

export interface Expense {
  id: number
  number: string
  description: string
  amount: Decimal
  paid_total: Decimal
  expense_date: string
  status: string
  attachment_name: string | null
  review_note: string | null
  expense_category_id: number
  category?: Named
  created_by?: string | null
  created_by_id: number | null
  payments?: Payment[]
}
