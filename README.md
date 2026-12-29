# Nexora ERP

A multi-organization ERP for small and medium-sized businesses: people, attendance, leave, payroll, stock, purchasing, sales, invoices, expenses and reports.

Laravel 13, React 19, TypeScript and MySQL 8.

![Dashboard](docs/screenshots/dashboard.png)

## What is interesting in here

- **Organizations are isolated three times over:** in the query scope, in validation, and in MySQL through composite foreign keys.
- **Stock cannot go wrong quietly.** Every change is locked, written to an append-only ledger and checked by a nightly job. Two orders cannot sell the same item.
- **Money never touches a float**, from the database to the browser.
- **Payslips explain themselves.** Tax rules are dated data, and each payslip keeps the calculation it was made with.
- **Approvals need a second person**, and the audit log records who did what.

| Stock ledger | Payslip |
| --- | --- |
| ![Stock ledger](docs/screenshots/stock-ledger.png) | ![Payslip](docs/screenshots/payslip.png) |

## Run it on your computer

You need PHP 8.3 or newer (with `pdo_mysql`, `gd`, `mbstring`, `intl`, `fileinfo`), Composer, Node.js 22.12 or newer, and MySQL 8. On Windows, [Laragon](https://laragon.org) covers PHP, Composer and MySQL. MariaDB, which XAMPP installs, has not been tested.

1. Create the databases:
   ```sql
   CREATE DATABASE nexora;
   CREATE DATABASE nexora_test;
   ```
2. Set up the API. On Windows use `copy` instead of `cp`.
   ```bash
   cd backend
   composer install
   cp .env.example .env
   php artisan key:generate
   ```
   Put your MySQL user and password in `backend/.env`, then load the tables and demo data:
   ```bash
   php artisan migrate --seed
   ```
3. Start three terminals:
   ```bash
   php artisan serve          # in backend
   php artisan queue:work     # in backend, sends notifications
   npm install && npm run dev # in frontend
   ```
4. Open http://localhost:5173 and sign in as `admin@nexora.test` with `Password123`. The other accounts are in [docs/demo-accounts.md](docs/demo-accounts.md).

## Tests

```bash
php artisan test      # in backend
npm test              # in frontend
npx playwright test   # in frontend, see docs/testing.md
```

## Documentation

- [Architecture, decisions and known limits](docs/architecture.md)
- [Database and ER diagrams](docs/database.md)
- [API guide](docs/api.md) and [OpenAPI file](docs/openapi.json)
- [Testing](docs/testing.md)
- [Deployment](docs/deployment.md)
- [Demo accounts](docs/demo-accounts.md)
