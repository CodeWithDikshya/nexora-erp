# Demo accounts

`php artisan migrate --seed` loads five months of invented trading for a fictional company. Every person and company in it is made up. It never runs when `APP_ENV=production`.

The password for every account is `Password123`.

| Email | Role | Try this |
| --- | --- | --- |
| `admin@nexora.test` | Organization Admin | Approve the submitted payroll, switch organization, read the audit log |
| `hr@nexora.test` | HR Manager | Review a leave request, correct attendance, prepare payroll |
| `inventory@nexora.test` | Inventory Manager | Create a purchase order, receive part of it |
| `accountant@nexora.test` | Accountant | Issue an invoice, record a payment, enter an expense |
| `sales@nexora.test` | Sales Manager | Create and confirm a sales order |
| `employee@nexora.test` | Employee | Check in, request leave, open a payslip |
| `super@nexora.test` | Super Admin | Add an organization, change a plan |

## A five-minute demo

1. As **sales**, create an order and confirm it. Stock is reserved.
2. As **inventory**, deliver half of it. Stock goes down and the ledger shows why.
3. As **accountant**, invoice the order, issue it and record a part payment. Download the PDF.
4. As **admin**, open the audit log and see all of it.
5. Still as **admin**, switch to Lakeside Traders. None of that data is there.

For a public demo, use a separate server with nothing real on it.
