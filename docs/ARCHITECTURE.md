````markdown
# Architecture

## 1. Overview

A multi-tenant billing and usage metering system built on Laravel 12, MySQL 8, and Redis 7, with a React frontend.

It provides:

- Merchant and plan management
- Customer subscriptions with effective-dated plan history
- Idempotent usage ingestion through a merchant API key
- Daily aggregation through queued, retry-safe jobs
- Monthly invoice generation with prorated allowances and overage
- A cached merchant dashboard
- Merchant and customer sign-in (Sanctum bearer tokens)
- Customer URL validation metered in units (2 units per successful call)

## 2. Layers

```
HTTP        Routes -> Middleware -> Form Requests -> Controllers -> API Resources
Services    Business rules, transactions, row locks (no HTTP knowledge)
Data        Eloquent models (tenant-scoped), query builder for hot paths
Storage     MySQL 8 (source of truth), Redis (cache, rate limits)
Async       Database queue -> AggregateUsageDayJob -> UsageAggregationService
Scheduler   usage:aggregate (daily 00:30 UTC), units:release-stale (every 5 min)
Frontend    React + Vite, calls /api/v1 through a dev proxy
```

Controllers are thin: validate, call one service, return a resource. Services hold the rules, so they can be tested without HTTP.

## 3. Authentication and tenant isolation

Two credential types:

| Caller              | Credential                                             | Routes                                                                    |
| ------------------- | ------------------------------------------------------ | ------------------------------------------------------------------------- |
| Machine integration | Merchant API key (`Authorization: Bearer sb_live_...`) | `/api/v1/usage`, `/plans`, `/customers`, `/subscriptions/*`, `/dashboard` |
| Browser user        | Sanctum token from sign-in                             | `/api/v1/merchant/*`, `/api/v1/customer/*`                                |

**API keys.** `AuthenticateMerchantApiKey` looks up the merchant by a 16-character prefix (indexed), then compares the SHA-256 hash with `hash_equals`. Only the prefix and hash are stored.

**User tokens.** `users.role` is `merchant_admin` or `customer`. `EnsureRole` checks the role. `BindUserTenant` binds the merchant from `users.merchant_id` and rejects inactive merchants. Customer accounts also carry `users.customer_id`, and every customer query is limited to that ID.

**Tenant binding.** Once authenticated, `current.merchant` is bound in the container. The `BelongsToMerchant` trait adds a global scope to tenant models and fills `merchant_id` on create. `Tenant::current()` throws if nothing is bound, so a query cannot run unscoped.

**Cross-tenant access** returns 404, not 403, so IDs are not revealed.

**Background jobs** have no request context, so they filter by `merchant_id` explicitly.

**Browser sessions** are stored in `sessionStorage` under a key per role, so a merchant tab and a customer tab can be signed in at the same time.

## 4. Usage ingestion

`POST /api/v1/usage`:

1. API key middleware binds the merchant.
2. Rate limit per merchant (`usage-ingest`, 600/min by default). The key is a hash of the bearer token, so it doesn't depend on merchant binding order.
3. Form Request validates the format, checks the customer belongs to the merchant and isn't deleted, and enforces a time window (7 days back, 5 minutes forward).
4. `INSERT IGNORE` keyed by `(merchant_id, event_id)`.
5. Inserted: 201. Not inserted: look up the existing row. Identical data gives 200 with `duplicate: true`. Different data gives 409.

The lookup in step 5 exists because `INSERT IGNORE` hides every error, not only duplicates.

## 5. Aggregation

For each merchant and UTC day:

1. **Claim.** Insert the run row if missing (unique on `(merchant_id, usage_date)`). Lock it and decide: a fresh `running` run is skipped; a stale one (over 15 minutes) or a finished one starts or resumes.
2. **Cutoff.** A new cycle records `cutoff_at = now - 5 min`. Retries reuse it, so every attempt sees the same data.
3. **Chunks.** Read in `(occurred_at, id)` keyset order, 5,000 rows per chunk. Each chunk's partial totals are stored under a unique `(run_id, chunk_index)`. A retry skips stored chunks and continues from the saved cursor.
4. **Finalize.** One transaction: lock the run, confirm this attempt still owns it, delete the day's aggregates, insert totals summed from chunks, mark the run complete, delete chunks.

Replacing totals rather than incrementing them means a rerun or a late event gives the same result as a clean run.

Today is never aggregated, because the dashboard reads it live from `usage_events`.

## 6. Billing

- Each plan period that overlaps the month becomes a segment.
- Base fee: `price × days ÷ days_in_month`, rounded half-up to cents.
- Allowance: `floor(included × days ÷ days_in_month)`.
- Overage: `max(0, usage − allowance) × overage_rate`, rounded half-up to cents.
- Each segment is priced independently. Segment allowances don't have to sum to the full month's allowance.
- Invoice generation locks the subscription and returns the existing invoice if one exists, so it's safe to repeat.
- Generation refuses to run until every covered day has a completed aggregation run.

All money is `DECIMAL` in the database and handled as strings with bcmath in PHP. No floats are used in billing.

## 7. URL validation and units

A customer calls `POST /api/v1/customer/url-validations`. Each successful call costs 2 units.

```
remaining = included_units - consumed_units - held_units      (per renewal cycle)
```

`UnitLedger` is the only class that changes a balance:

| Step    | Method                 | What happens                                                                                                                                                                                                                                              |
| ------- | ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| Reserve | `reserve()`            | Lock the subscription row. Create the cycle if missing. Hold 2 units only if `consumed + held + 2 <= included`, enforced by a conditional `UPDATE`. Insert a `pending` transaction. Rejections are recorded with 0 units and the validator is not called. |
| Execute | `UrlValidationService` | Call the validator outside any transaction, so no lock is held during the HTTP call.                                                                                                                                                                      |
| Commit  | `commit()`             | On success: held becomes consumed, transaction becomes `success`, and a `usage_events` row (metric `url_validation`, quantity 2) is written so invoicing stays consistent.                                                                                |
| Release | `release()`            | On failure: the hold is returned, transaction becomes `failed`, balance is unchanged.                                                                                                                                                                     |

Outcomes are recorded in `unit_transactions` with statuses `pending`, `success`, `failed`, or `rejected`, along with the URL, endpoint, plan code, units, remaining units, and timestamp.

**Renewal.** Cycles start on the subscription's start-day anniversary, not the calendar month, with month-end clamping (a subscription started on Jan 31 renews on Feb 28). Invoices still use calendar months, so the two can differ.

**Plan changes.** The cycle's `included_units` is refreshed on the next reserve, so an upgrade takes effect immediately.

**Crash recovery.** A process that dies between reserve and commit leaves a `pending` hold. `units:release-stale` releases holds older than 10 minutes, so the customer receives that check free.

## 8. Plan history

`subscription_plan_periods` is append-only, except that `effective_to` can be closed. A plan change:

1. Locks the subscription row.
2. Closes the open period at the effective time.
3. Opens a new period with snapshot prices.
4. Dispatches `SubscriptionPlanChanged`. The listener runs after commit.

Generated-column unique indexes enforce one open period per subscription and one active subscription per customer. The model rejects updates to any column except `effective_to`, and rejects deletes.

## 9. Caching

| Data                                             | Key                                  | TTL    | Cleared by                  |
| ------------------------------------------------ | ------------------------------------ | ------ | --------------------------- |
| Closed-day top customers, previous window, trend | `dashboard:{merchant}:{name}:{date}` | 1 hour | `UsageAggregationCompleted` |
| Current plans                                    | `dashboard:{merchant}:current_plans` | 1 hour | `SubscriptionPlanChanged`   |
| Today's usage                                    | not cached                           | n/a    | n/a                         |

Keys carry a merchant tag, so `flush()` clears one merchant only. The TTL is a safety net; correctness comes from invalidation.

## 10. Events and listeners

| Event                       | Fired by                      | Listener                                          |
| --------------------------- | ----------------------------- | ------------------------------------------------- |
| `SubscriptionPlanChanged`   | subscribe, change plan        | `InvalidateMerchantDashboardCache` (after commit) |
| `UsageAggregationCompleted` | end of successful aggregation | `InvalidateMerchantDashboardCache` (after commit) |

## 11. API surface

| Area            | Prefix               | Auth                                                                         |
| --------------- | -------------------- | ---------------------------------------------------------------------------- |
| Auth            | `/api/v1/auth/*`     | Public (rate limited) for sign-in and sign-up; Sanctum for `me` and `logout` |
| Merchant portal | `/api/v1/merchant/*` | Sanctum, `merchant_admin`                                                    |
| Customer portal | `/api/v1/customer/*` | Sanctum, `customer`                                                          |
| Machine API     | `/api/v1/*`          | Merchant API key                                                             |

## 12. Scheduler and workers

| Command               | Schedule        | Purpose                                      |
| --------------------- | --------------- | -------------------------------------------- |
| `usage:aggregate`     | Daily 00:30 UTC | Queue aggregation for the last 3 closed days |
| `units:release-stale` | Every 5 minutes | Release abandoned validation holds           |

Queue workers (`queue:work`) must run continuously. The database queue is suitable for development. Production should use Redis or SQS workers.

## 13. Error handling

- Validation errors: 422 with field-level messages.
- Authentication failure: 401. Role or tenant rejection: 403.
- Not found, including cross-tenant: 404.
- Business rule violations: `BusinessException` renders as JSON with its status code. Conflicts (for example, deleting a plan in use) are 409.
- Insufficient units: 402, with the validator not called.
- Validator failure: 502, with the hold released and no charge.
- Rate limit: 429 with `Retry-After`.
- Unexpected errors are logged and return a generic 500.

## 14. Key trade-offs and known limits

- **Pooled usage.** All metrics share one allowance per plan. Per-metric allowances would need a `billable_metric` column.
- **Aggregation lookback.** Events received more than 3 days after their occurred date are not aggregated automatically. A manual `usage:aggregate --date` run covers them.
- **Crash between validator success and commit.** The customer keeps the check free. Full protection needs reconciliation with the validator via an idempotency key.
- **Validator `valid: false`.** Currently charged as a successful call. Confirm this is the intended product rule.
- **Dashboard in PHP.** Top-N, drops, and projection are computed in PHP. A monthly rollup table would be the next step at much larger scale.
- **Invoices are command-driven.** The merchant UI can trigger generation, but there's no scheduled invoice run.
- **Token lifetime.** Sanctum tokens don't expire by default.
- **Single-process rate limiting.** The cache-backed limiter is per-store, so it's only global if the cache is shared (Redis).

## 15. Future extensions

- Per-metric billing and allowances
- Scheduled invoice generation with a notification step
- Token expiry and rotation for API keys
- Validator reconciliation with stored upstream job IDs
- Monthly rollup tables for dashboard scale
- Email verification and password reset
````
