# Subscription Billing & Usage Metering System

A multi-tenant Laravel 12 application for subscription plans, customer subscriptions with effective-dated plan history, idempotent usage ingestion, background daily aggregation, billing with prorated allowances and overage, and a cached dashboard.

**Stack:** PHP 8.3, Laravel, MySQL 8, Redis (cache and rate limiting), bcmath for money, Predis, PHPUnit.

## Requirements

- PHP 8.3 with extensions: `openssl`, `curl`, `fileinfo`, `mbstring`, `pdo_mysql`, `zip`, `intl`, `sodium`, `bcmath`
- Composer 2
- MySQL 8.0 or later (generated columns and `CHECK` constraints are required)
- Redis 7 (Docker or Memurai)

## Setup

```powershell
git clone <repository-url> subscription-billing
cd subscription-billing
composer install
copy .env.example .env
php artisan key:generate
```

Create the databases:

```powershell
mysql -u root -p -e "CREATE DATABASE subscription_billing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p -e "CREATE DATABASE subscription_billing_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Edit `.env` (database, `CACHE_STORE=redis`, `REDIS_CLIENT=predis`, `QUEUE_CONNECTION=database`), then:

```powershell
php artisan migrate --seed
```

## Running the application

Three processes, in three terminals:

```powershell
php artisan serve                      # API at http://127.0.0.1:8000
php artisan queue:work --tries=5       # background aggregation
php artisan schedule:work              # local scheduler (production uses cron)
```

## Creating a merchant and API key

```powershell
php artisan merchant:create "Acme Live" acme-live
```

The API key is printed once. It is not stored anywhere in plain text. Only a prefix and a SHA-256 hash are kept.

## API overview

All endpoints are under `/api/v1` and require `Authorization: Bearer <api-key>`.

| Method         | Endpoint                          | Purpose                                                                                   |
| -------------- | --------------------------------- | ----------------------------------------------------------------------------------------- |
| POST           | `/usage`                          | Ingest one usage event (201 new, 200 duplicate, 409 conflicting replay, 429 rate limited) |
| GET/POST       | `/plans`                          | List, create                                                                              |
| GET/PUT/DELETE | `/plans/{id}`                     | Show, update, delete (409 if used by subscriptions)                                       |
| GET/POST       | `/customers`                      | List, create                                                                              |
| GET/PUT/DELETE | `/customers/{id}`                 | Show, update, delete (409 if active subscription)                                         |
| POST           | `/customers/{id}/subscription`    | Subscribe to a plan                                                                       |
| POST           | `/subscriptions/{id}/change-plan` | Change plan with an effective date                                                        |
| GET            | `/subscriptions/{id}/history`     | Effective-dated plan history                                                              |
| GET            | `/dashboard`                      | Five metrics, cached in Redis                                                             |

### Example: ingest usage

```powershell
$h = @{ Authorization = "Bearer $key"; Accept = "application/json" }
$body = @{
    event_id    = "evt_1001"
    customer_id = "cust_100"
    metric      = "api_calls"
    quantity    = 5
    occurred_at = (Get-Date).ToUniversalTime().AddMinutes(-5).ToString("yyyy-MM-ddTHH:mm:ssZ")
} | ConvertTo-Json

Invoke-RestMethod -Method Post -Uri http://127.0.0.1:8000/api/v1/usage -Headers $h -ContentType "application/json" -Body $body
```

Sending the same body again returns `duplicate: true` with status 200.

## Background processing

```powershell
php artisan usage:aggregate                       # last 3 closed days, all active merchants
php artisan usage:aggregate --date=2026-12-20     # one closed day
php artisan usage:aggregate --date=2026-12-20 --merchant=3
php artisan billing:invoices 2026-12              # invoices for a closed month (safe to re-run)
```

The scheduler runs aggregation daily at 00:30 UTC.

## Testing

```powershell
php artisan test
```

Tests run against MySQL, not SQLite, because the schema relies on generated columns and `CHECK` constraints. The concurrency checks are scripts that commit real rows:

```powershell
powershell -ExecutionPolicy Bypass -File scripts\run-ingest-race.ps1
powershell -ExecutionPolicy Bypass -File scripts\run-plan-race.ps1
```

Test results: `<PASTE: php artisan test summary>`

## Design highlights

- **Tenant isolation:** an API key middleware binds the merchant. A global scope on every tenant model filters queries. Cross-tenant lookups return 404.
- **Idempotent ingestion:** a unique key on `(merchant_id, event_id)` with `INSERT IGNORE`. No check-then-insert race.
- **Retry-safe aggregation:** one run per merchant per day, 5,000-event keyset chunks, each chunk stored once, finalize replaces (never adds).
- **Exact money:** all money is `DECIMAL` and computed with bcmath strings. No floats anywhere in billing.
- **Plan history:** periods store price snapshots. Only `effective_to` may change, enforced in the model and by generated-column unique indexes.
- **Cache correctness:** closed days are cached and invalidated by aggregation and plan-change events after commit. Today is read live.

See `docs/ARCHITECTURE.md`, `docs/DATABASE_SCHEMA.md`, and `docs/REQUIREMENTS_TRACKER.md`.

## Scale results (development machine)

- Hardware: `<PASTE: CPU, RAM, disk>`
- Events: 5,000,000 across 1,000 customers, 24 days
- Aggregation time for 24 days: `<PASTE>`
- Raw total equals aggregated total: `<PASTE: yes/no and both values>`
- Dashboard cold / warm: `<PASTE> ms / <PASTE> ms`

These numbers describe this development setup only. They are not a production capacity claim.

## Known limitations

- The dashboard is JSON only. A browser login and Blade page are not built.
- Invoices are generated by an artisan command. There is no HTTP endpoint for generation.
- Usage from all metrics is pooled against one allowance per plan. Per-metric allowances would need a schema change.
- Events received more than 3 days after their occurred date are not aggregated automatically. A manual `--date` run covers them.
- Merchant creation is a console command. Merchant self-service and key rotation are out of scope.
- Projected overage is not separated by currency.
