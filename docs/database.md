# Database

MySQL 8, InnoDB. This diagram is generated from the migrated database, split by area so it stays readable.

Every table that belongs to an organization has an `organization_id`. It is left out of the diagrams because it would connect every box to `organizations`.

## Rules the database enforces

| Rule | How |
| --- | --- |
| A record can only point at records of its own organization | Composite foreign keys on `(organization_id, …_id)` that reference a unique `(organization_id, id)` |
| Stock and reservations are never negative, and reserved never exceeds on hand | `CHECK` on `stock_levels` |
| Received never exceeds ordered, delivered never exceeds sold | `CHECK` on `purchase_order_items` and `sales_order_items` |
| A payment is above zero and settles exactly one thing | `CHECK` on `payments` across `invoice_id`, `purchase_order_id` and `expense_id` |
| A double click cannot pay, receive or deliver twice | Unique `(organization_id, request_key)` |
| Document numbers are never reused | Unique `(organization_id, number)` |
| Records in use cannot be deleted | Foreign keys use `RESTRICT`; only a document's own lines cascade |

## Relationships worth knowing

- **`organization_user` is a membership, not only a link.** Roles hang off it through `membership_roles`, so one login can be an accountant in one organization and an employee in another.
- **`stock_levels` holds the balance, `stock_movements` holds the reason.** Both change in one transaction. `php artisan stock:reconcile` proves they agree and runs every night.
- **A payslip keeps its own copy of the calculation** in `payslips.calculation`. Changing a tax rule later never changes an old payslip.
- **Order, invoice and purchase lines copy the description, price and tax rate**, so later product changes do not rewrite history.
- **`invoices.number` is empty until the invoice is issued.** An abandoned draft leaves no gap.

## Organizations and access

```mermaid
erDiagram
    users ||--o{ organization_user : "user_id"
    organizations ||--o{ organization_user : "organization_id"
    organization_user ||--o{ membership_roles : "membership_id"
    roles ||--o{ membership_roles : "role_id"
    permissions ||--o{ role_permissions : "permission_id"
    roles ||--o{ role_permissions : "role_id"
    subscription_plans ||--o{ subscriptions : "subscription_plan_id"
    organizations ||--o| subscriptions : "organization_id"
    organizations {
        varchar name
        varchar slug
        varchar email
        varchar phone
        varchar address
        varchar tax_number
        char currency
        varchar timezone
        tinyint fiscal_year_start_month
        tinyint fiscal_year_start_day
        varchar status
        json settings
    }
    users {
        varchar name
        varchar email
        timestamp email_verified_at
        tinyint is_platform_admin
        tinyint is_active
        timestamp last_login_at
    }
    organization_user {
        bigint user_id FK
        tinyint is_active
    }
    membership_roles {
        bigint membership_id FK
        bigint role_id FK
    }
    roles {
        varchar key
        varchar name
        varchar description
    }
    role_permissions {
        bigint role_id FK
        bigint permission_id FK
    }
    permissions {
        varchar key
    }
    subscriptions {
        bigint subscription_plan_id FK
        date starts_at
        date ends_at
    }
    subscription_plans {
        varchar name
        decimal monthly_price
        int max_users
        int max_employees
        tinyint is_active
    }
    number_sequences {
        varchar type
        varchar period
        int last_number
    }
    tax_rates {
        varchar name
        decimal rate
        tinyint is_active
    }
    notifications {
        varchar type
        varchar notifiable_type
        bigint notifiable_id
        json data
        timestamp read_at
    }
    audit_logs {
        bigint user_id FK
        varchar action
        varchar subject_type
        bigint subject_id
        varchar subject_label
        json changes
        varchar ip_address
    }
```

## People and attendance

```mermaid
erDiagram
    departments |o--o{ employees : "department_id"
    designations |o--o{ employees : "designation_id"
    employees ||--o{ employee_documents : "employee_id"
    employees ||--o{ attendance_records : "employee_id"
    employees ||--o{ leave_balances : "employee_id"
    leave_types ||--o{ leave_balances : "leave_type_id"
    employees ||--o{ leave_requests : "employee_id"
    leave_types ||--o{ leave_requests : "leave_type_id"
    employees {
        bigint user_id FK
        varchar employee_code
        varchar first_name
        varchar last_name
        varchar email
        varchar phone
        date date_of_birth
        varchar gender
        varchar address
        varchar emergency_contact_name
        varchar emergency_contact_phone
        bigint department_id FK
        bigint designation_id FK
        date joining_date
        date left_on
        varchar status
    }
    departments {
        varchar name
        varchar description
    }
    designations {
        varchar name
        varchar description
    }
    employee_documents {
        bigint employee_id FK
        varchar name
        varchar path
        varchar mime_type
        int size
        bigint uploaded_by FK
    }
    attendance_records {
        bigint employee_id FK
        date work_date
        datetime check_in_at
        datetime check_out_at
        smallint late_minutes
        smallint worked_minutes
        smallint overtime_minutes
        varchar note
        bigint corrected_by FK
    }
    work_schedules {
        time start_time
        time end_time
        smallint grace_minutes
        smallint break_minutes
        json working_days
    }
    holidays {
        varchar name
        date date
    }
    leave_types {
        varchar name
        decimal days_per_year
        tinyint is_paid
        tinyint is_active
    }
    leave_balances {
        bigint employee_id FK
        bigint leave_type_id FK
        smallint year
        decimal entitled_days
        decimal used_days
    }
    leave_requests {
        bigint employee_id FK
        bigint leave_type_id FK
        date start_date
        date end_date
        decimal days
        varchar reason
        varchar status
        bigint reviewed_by FK
        timestamp reviewed_at
        varchar review_note
    }
```

## Payroll

```mermaid
erDiagram
    employees ||--o{ salary_structures : "employee_id"
    salary_components ||--o{ salary_structure_items : "salary_component_id"
    salary_structures ||--o{ salary_structure_items : "salary_structure_id"
    payroll_rule_sets ||--o{ payrolls : "payroll_rule_set_id"
    employees ||--o{ payslips : "employee_id"
    payrolls ||--o{ payslips : "payroll_id"
    payslips ||--o{ payroll_items : "payslip_id"
    salary_structures {
        bigint employee_id FK
        decimal basic_salary
        date effective_from
    }
    salary_structure_items {
        bigint salary_structure_id FK
        bigint salary_component_id FK
        decimal value
    }
    salary_components {
        varchar name
        varchar type
        varchar calculation
        tinyint affects_taxable_income
        tinyint is_active
    }
    payroll_rule_sets {
        varchar name
        date effective_from
        json tax_brackets
        decimal overtime_multiplier
        tinyint deduct_absence
    }
    payrolls {
        varchar number
        date period_start
        date period_end
        varchar status
        bigint payroll_rule_set_id FK
        int employee_count
        decimal gross_total
        decimal deduction_total
        decimal tax_total
        decimal net_total
        bigint created_by FK
        bigint approved_by FK
        timestamp approved_at
        timestamp paid_at
    }
    payslips {
        bigint payroll_id FK
        bigint employee_id FK
        decimal basic_salary
        decimal gross_pay
        decimal total_deductions
        decimal tax
        decimal net_pay
        json calculation
    }
    payroll_items {
        bigint payslip_id FK
        varchar type
        varchar name
        decimal amount
    }
```

## Inventory

```mermaid
erDiagram
    product_categories |o--o{ products : "product_category_id"
    tax_rates |o--o{ products : "tax_rate_id"
    products ||--o{ stock_levels : "product_id"
    warehouses ||--o{ stock_levels : "warehouse_id"
    products ||--o{ stock_movements : "product_id"
    warehouses ||--o{ stock_movements : "warehouse_id"
    products ||--o{ stock_adjustments : "product_id"
    warehouses ||--o{ stock_adjustments : "warehouse_id"
    warehouses ||--o{ stock_transfers : "from_warehouse_id"
    warehouses ||--o{ stock_transfers : "to_warehouse_id"
    products ||--o{ stock_transfer_items : "product_id"
    stock_transfers ||--o{ stock_transfer_items : "stock_transfer_id"
    product_categories {
        varchar name
        varchar description
    }
    products {
        bigint product_category_id FK
        bigint tax_rate_id FK
        varchar sku
        varchar name
        text description
        varchar unit
        decimal purchase_price
        decimal selling_price
        decimal average_cost
        decimal reorder_level
        varchar image_path
        tinyint is_active
    }
    warehouses {
        varchar name
        varchar code
        varchar address
        tinyint is_active
    }
    stock_levels {
        bigint product_id FK
        bigint warehouse_id FK
        decimal on_hand
        decimal reserved
    }
    stock_movements {
        bigint product_id FK
        bigint warehouse_id FK
        varchar type
        decimal quantity
        decimal balance_after
        decimal unit_cost
        varchar reference_type
        bigint reference_id
        varchar reference_number
        bigint created_by FK
    }
    stock_adjustments {
        varchar number
        bigint product_id FK
        bigint warehouse_id FK
        decimal quantity_change
        varchar reason
        varchar note
        bigint created_by FK
    }
    stock_transfers {
        varchar number
        bigint from_warehouse_id FK
        bigint to_warehouse_id FK
        varchar note
        bigint created_by FK
    }
    stock_transfer_items {
        bigint stock_transfer_id FK
        bigint product_id FK
        decimal quantity
    }
```

## Purchasing

```mermaid
erDiagram
    products ||--o{ purchase_requisition_items : "product_id"
    purchase_requisitions ||--o{ purchase_requisition_items : "purchase_requisition_id"
    purchase_requisitions |o--o{ purchase_orders : "purchase_requisition_id"
    suppliers ||--o{ purchase_orders : "supplier_id"
    warehouses ||--o{ purchase_orders : "warehouse_id"
    products ||--o{ purchase_order_items : "product_id"
    purchase_orders ||--o{ purchase_order_items : "purchase_order_id"
    purchase_orders ||--o{ goods_receipts : "purchase_order_id"
    goods_receipts ||--o{ goods_receipt_items : "goods_receipt_id"
    purchase_order_items ||--o{ goods_receipt_items : "purchase_order_item_id"
    suppliers {
        varchar name
        varchar contact_person
        varchar email
        varchar phone
        varchar address
        varchar tax_number
        tinyint is_active
    }
    purchase_requisitions {
        varchar number
        varchar status
        varchar note
        bigint created_by FK
        bigint reviewed_by FK
        timestamp reviewed_at
    }
    purchase_requisition_items {
        bigint purchase_requisition_id FK
        bigint product_id FK
        decimal quantity
    }
    purchase_orders {
        varchar number
        bigint supplier_id FK
        bigint warehouse_id FK
        bigint purchase_requisition_id FK
        varchar status
        date order_date
        date expected_date
        decimal subtotal
        decimal discount_total
        decimal tax_total
        decimal total
        decimal received_value
        decimal paid_total
        varchar notes
        bigint created_by FK
        bigint approved_by FK
        timestamp approved_at
    }
    purchase_order_items {
        bigint purchase_order_id FK
        bigint product_id FK
        varchar description
        decimal quantity
        decimal unit_price
        decimal discount_percent
        decimal tax_percent
        decimal discount_amount
        decimal tax_amount
        decimal line_total
        decimal received_quantity
    }
    goods_receipts {
        varchar number
        bigint purchase_order_id FK
        char request_key
        varchar note
        bigint created_by FK
    }
    goods_receipt_items {
        bigint goods_receipt_id FK
        bigint purchase_order_item_id FK
        decimal quantity
    }
```

## Sales and finance

```mermaid
erDiagram
    customers ||--o{ sales_orders : "customer_id"
    warehouses ||--o{ sales_orders : "warehouse_id"
    products ||--o{ sales_order_items : "product_id"
    sales_orders ||--o{ sales_order_items : "sales_order_id"
    sales_orders ||--o{ deliveries : "sales_order_id"
    deliveries ||--o{ delivery_items : "delivery_id"
    sales_order_items ||--o{ delivery_items : "sales_order_item_id"
    customers ||--o{ invoices : "customer_id"
    sales_orders |o--o{ invoices : "sales_order_id"
    invoices ||--o{ invoice_items : "invoice_id"
    products |o--o{ invoice_items : "product_id"
    expenses |o--o{ payments : "expense_id"
    invoices |o--o{ payments : "invoice_id"
    purchase_orders |o--o{ payments : "purchase_order_id"
    warehouses ||--o{ purchase_orders : "warehouse_id"
    expense_categories ||--o{ expenses : "expense_category_id"
    customers {
        varchar name
        varchar contact_person
        varchar email
        varchar phone
        varchar address
        varchar tax_number
        tinyint is_active
    }
    sales_orders {
        varchar number
        bigint customer_id FK
        bigint warehouse_id FK
        varchar status
        date order_date
        decimal subtotal
        decimal discount_total
        decimal tax_total
        decimal total
        varchar notes
        bigint created_by FK
        timestamp confirmed_at
    }
    sales_order_items {
        bigint sales_order_id FK
        bigint product_id FK
        varchar description
        decimal quantity
        decimal unit_price
        decimal discount_percent
        decimal tax_percent
        decimal discount_amount
        decimal tax_amount
        decimal line_total
        decimal delivered_quantity
    }
    deliveries {
        varchar number
        bigint sales_order_id FK
        char request_key
        varchar note
        bigint created_by FK
    }
    delivery_items {
        bigint delivery_id FK
        bigint sales_order_item_id FK
        decimal quantity
    }
    invoices {
        varchar number
        bigint customer_id FK
        bigint sales_order_id FK
        varchar status
        date issue_date
        date due_date
        decimal subtotal
        decimal discount_total
        decimal tax_total
        decimal total
        decimal paid_total
        varchar notes
        varchar void_reason
        bigint created_by FK
    }
    invoice_items {
        bigint invoice_id FK
        bigint product_id FK
        varchar description
        decimal quantity
        decimal unit_price
        decimal discount_percent
        decimal tax_percent
        decimal discount_amount
        decimal tax_amount
        decimal line_total
    }
    payments {
        varchar number
        varchar direction
        bigint invoice_id FK
        bigint purchase_order_id FK
        bigint expense_id FK
        decimal amount
        varchar method
        varchar reference
        date paid_on
        char request_key
        bigint created_by FK
    }
    expenses {
        varchar number
        bigint expense_category_id FK
        varchar description
        decimal amount
        decimal paid_total
        date expense_date
        varchar status
        varchar attachment_path
        varchar attachment_name
        bigint created_by FK
        bigint reviewed_by FK
        timestamp reviewed_at
        varchar review_note
    }
    expense_categories {
        varchar name
        varchar description
    }
```
