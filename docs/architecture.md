# Architecture

One Laravel API, one React app and one MySQL database, shared by many organizations.

```mermaid
flowchart LR
  browser[Browser<br/>React app] -->|HTTPS, session cookie| nginx[Nginx]
  nginx -->|static files| dist[frontend/dist]
  nginx -->|/api, /sanctum| api[Laravel API]
  api --> db[(MySQL)]
  api --> files[Private file storage]
  api -->|queued jobs| db
  worker[Queue worker] --> db
  cron[Scheduler] --> db
```

## How a request is handled

1. **Sanctum** checks the session cookie and the CSRF token.
2. **`ResolveOrganization`** reads the `X-Organization-Id` header, checks that the user has an active membership there, and loads their permissions from it. The header is only a wish; the membership decides.
3. **Route binding** looks the record up through the organization scope. Another organization's record is a 404, the same as one that does not exist.
4. **`can:`** on the route checks one permission. Policies add rules about the record itself, such as "your own payslip".
5. **A form request** validates the input. Ids are only accepted if they belong to the same organization.
6. **A service** does the work in one transaction, writes the audit record and raises an event.
7. **An API resource** shapes the answer. Notifications go out from the queue after the transaction commits.

## Where things are

| Folder | What belongs there |
| --- | --- |
| `backend/app/Http/Controllers` | Reads the request, calls one service, returns a resource |
| `backend/app/Services` | Business rules, transactions and locks |
| `backend/app/Support` | Tenancy, money, list queries and status checks |
| `backend/app/Enums` | Every permission, role and status |
| `backend/app/Events`, `Listeners`, `Notifications` | What happens after a workflow step |
| `frontend/src/features` | One folder per module |
| `frontend/src/components/shared` | The table, form, dialog and document parts that modules reuse |

## Decisions

**One database with an organization column.** A database per organization isolates better but makes migrations and platform totals harder. Three layers make the shared one safe: a query scope that throws when no organization is set, scoped validation rules, and composite foreign keys that make MySQL itself refuse a cross-organization link.

**Session cookies instead of tokens.** The React app is first-party, so Sanctum's cookie mode fits. The cookie is `HttpOnly`, which keeps it out of reach of injected scripts. The cost is that the app and the API must share a top-level domain.

**Money is decimal from end to end.** `DECIMAL` columns, `brick/math` in PHP, and strings in JSON. The browser never calculates a total: the invoice form asks the API, using the same code that saves the invoice.

**A stock ledger with a locked balance.** Reading the balance from the ledger every time is slow, and a balance alone cannot explain itself. So every change locks the product row, then the stock row, updates the balance and appends a ledger line. Lines are processed in product order, so two orders cannot deadlock each other.

**Stock is reserved at confirmation and leaves at delivery.** Without reservations, two salespeople could promise the same item.

**Approvals need a second person.** The creator cannot approve their own payroll, purchase order, requisition or expense. A setting relaxes this for one-admin organizations, and the audit log marks each case.

**Audit records are written by hand in the services.** Automatic model events would record every technical write and miss the meaning. A service knows that this was "invoice voided, reason: wrong customer".

**A database queue, no Redis.** It is one less server to run at this size. Changing `QUEUE_CONNECTION` and `CACHE_STORE` moves both to Redis later.

**Payroll rules are dated data.** Brackets and the overtime rate live in `payroll_rule_sets` with a start date. A payroll uses the set in force on its last day. A set that has been used cannot be edited, only followed by a newer one.

## Known limits

- It is not an accounting ledger. Revenue is issued invoices before tax. Payroll and stock purchases are reported separately, so revenue minus expenses is not profit.
- Payroll rates are examples. An accountant must confirm them before real use.
- One work schedule per organization, and one-day overtime only. There are no rotating shifts.
- No supplier bills, credit notes, returns, payment reversals or customer price lists.
- Dates are shown in AD. There is no Bikram Sambat calendar yet.
- PDFs use an English layout. The PDF library does not shape Devanagari text correctly.
- Plans limit users and employees, but there is no online billing.
