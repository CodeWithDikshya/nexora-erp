# API

Base address: `/api/v1`. The full reference is `docs/openapi.json` (OpenAPI 3.1). While the API runs locally, browse it at `http://localhost:8000/docs/api`.

**Postman:** choose Import and select `docs/openapi.json`. Refresh the file with `php artisan scramble:export --path=../docs/openapi.json`.

## Signing in

1. `GET /sanctum/csrf-cookie` sets the `XSRF-TOKEN` cookie.
2. `POST /api/v1/auth/login` with `email` and `password`.
3. Send the cookies with every request, plus these headers:

| Header | Value |
| --- | --- |
| `Accept` | `application/json` |
| `Origin` | The app's address, listed in `SANCTUM_STATEFUL_DOMAINS` |
| `X-XSRF-TOKEN` | The URL-decoded value of the `XSRF-TOKEN` cookie |
| `X-Organization-Id` | The organization to work in; the first one is used if it is missing |

`GET /api/v1/auth/me` returns the user, their organizations, and their roles and permissions in the current one.

## Lists

Lists accept `page`, `per_page` (100 at most), `search`, `sort` (`name`, or `-name` for descending), `from`, `to` and the filters of each module. Unknown sort columns are ignored.

```json
{ "data": [], "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 0 } }
```

## Answers

Money and quantities are strings, such as `"1250.50"`. Dates are `YYYY-MM-DD` and times are UTC.

| Status | Meaning |
| --- | --- |
| 401 | Not signed in |
| 403 | Signed in, but not allowed |
| 404 | Does not exist, or belongs to another organization |
| 409 | The record's current state does not allow it; `code` says why, for example `insufficient_stock` |
| 419 | The CSRF token expired; fetch the cookie again |
| 422 | The input is wrong; `errors` lists the fields |
| 429 | Too many requests |

## Sending something once

Payments, goods receipts and deliveries need a `request_key` (a UUID made by the client). Sending the same key again returns the current state and changes nothing.
