# Testing

| Suite | Command | What it covers |
| --- | --- | --- |
| Backend | `php artisan test` in `backend` | Money, payroll maths, every workflow, permissions, isolation |
| Components | `npm test` in `frontend` | Formatting, forms and the menu per role |
| Browser | `npx playwright test` in `frontend` | Complete workflows across several roles |

**Backend tests use MySQL, not SQLite**, because locks, `CHECK` rules and composite keys are part of what is tested. Create the database once: `CREATE DATABASE nexora_test;`. The connection comes from `backend/.env`.

**Browser tests change data.** Start from fresh demo data with the API, a queue worker and the app all running:

```bash
php artisan migrate:fresh --seed     # in backend; this deletes everything in the database
npm run build && npm run preview     # in frontend
npx playwright install chromium      # the first time only
npx playwright test
```

Set `E2E_CHANNEL=chrome` to use the Chrome you already have. Sign-in is limited to five tries a minute per address, so wait a minute between quick reruns.

`SCREENSHOTS=1 npx playwright test screenshots` refreshes `docs/screenshots`.
