````markdown
# Database Schema

MySQL 8.0 or later. Money is stored as `DECIMAL` (plan prices `12,2`, unit prices `12,4`, invoice totals `12,2`). Timestamps are UTC. Sub-second precision (`DATETIME(6)`) is used where ordering or idempotency depends on it.

## 1. Tables at a glance

| Table                                                               | Purpose                                              | Key constraints                                                                                                                                          |
| ------------------------------------------------------------------- | ---------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `merchants`                                                         | Tenants and hashed API keys                          | Unique `slug`, unique `api_key_hash`, indexed `api_key_prefix`                                                                                           |
| `users`                                                             | Dashboard and portal sign-in accounts                | Unique `email`, FK `merchant_id` (nullable), FK `customer_id` (nullable), `role`                                                                         |
| `plans`                                                             | Price and allowance catalog (soft deletes)           | Unique `(merchant_id, code)`                                                                                                                             |
| `customers`                                                         | A merchant's customers (soft deletes)                | Unique `(merchant_id, external_id)`, index `(merchant_id, email)`                                                                                        |
| `subscriptions`                                                     | One customer's subscription over time                | Generated `active_customer_key`, unique: one active per customer                                                                                         |
| `subscription_plan_periods`                                         | Effective-dated plan history with price snapshots    | Unique `(subscription_id, effective_from)`, generated `open_period_key` unique (one open period per subscription), `CHECK effective_to > effective_from` |
| `usage_events`                                                      | Append-only raw usage                                | Unique `(merchant_id, event_id)` (idempotency), index `(merchant_id, occurred_at)`, `CHECK quantity > 0`                                                 |
| `daily_usage_aggregates`                                            | Totals per customer, day, and metric                 | Unique `(merchant_id, customer_id, usage_date, metric)`                                                                                                  |
| `usage_aggregation_runs`                                            | One run per merchant per day                         | Unique `(merchant_id, usage_date)`                                                                                                                       |
| `usage_aggregation_chunks`                                          | Temporary partial totals, deleted on finalize        | Unique `(run_id, chunk_index)`                                                                                                                           |
| `invoices`                                                          | One invoice per subscription per billing month       | Unique `(subscription_id, period_start)`, unique `invoice_number`                                                                                        |
| `invoice_lines`                                                     | Base fee and overage lines with audit JSON           | FK to invoices (cascade), FK to plan periods (nullable)                                                                                                  |
| `unit_cycles`                                                       | Unit balance per subscription per renewal period     | Unique `(subscription_id, cycle_start)`, unsigned counters                                                                                               |
| `unit_transactions`                                                 | History of every unit deduction, hold, and rejection | Indexes `(customer_id, created_at)` and `(status, created_at)`                                                                                           |
| `personal_access_tokens`                                            | Sanctum bearer tokens                                | Created by Sanctum migration                                                                                                                             |
| `cache`, `jobs`, `failed_jobs`, `password_reset_tokens`, `sessions` | Laravel defaults                                     | n/a                                                                                                                                                      |

## 2. Table definitions

### merchants

| Column                 | Type               | Null | Notes                                                |
| ---------------------- | ------------------ | ---- | ---------------------------------------------------- |
| id                     | BIGINT UNSIGNED PK | no   |                                                      |
| name                   | VARCHAR(150)       | no   |                                                      |
| slug                   | VARCHAR(150)       | no   | Unique                                               |
| api_key_prefix         | VARCHAR(16)        | no   | Indexed, used for lookup                             |
| api_key_hash           | CHAR(64)           | no   | SHA-256 of the full key, unique                      |
| status                 | VARCHAR(20)        | no   | Default `active`. Suspended merchants are locked out |
| created_at, updated_at | TIMESTAMP          | yes  |                                                      |

### users

| Column            | Type               | Null | Notes                                                           |
| ----------------- | ------------------ | ---- | --------------------------------------------------------------- |
| id                | BIGINT UNSIGNED PK | no   |                                                                 |
| merchant_id       | BIGINT UNSIGNED FK | yes  | `merchants.id`, nullable, `ON DELETE SET NULL`                  |
| customer_id       | BIGINT UNSIGNED FK | yes  | `customers.id`, `ON DELETE SET NULL`. Set for customer accounts |
| name              | VARCHAR(255)       | no   |                                                                 |
| email             | VARCHAR(255)       | no   | Unique (Laravel default)                                        |
| role              | VARCHAR(20)        | no   | `merchant_admin` or `customer`, default `merchant_admin`        |
| password          | VARCHAR(255)       | no   | Hashed                                                          |
| email_verified_at | TIMESTAMP          | yes  | Not used yet                                                    |
| remember_token    | VARCHAR(100)       | yes  |                                                                 |

Index `(merchant_id, role)`.

Note: the seeded `test@example.com` row has no `merchant_id`, so it cannot sign in to the merchant area.

### plans

| Column                             | Type               | Null | Notes                        |
| ---------------------------------- | ------------------ | ---- | ---------------------------- |
| id                                 | BIGINT UNSIGNED PK | no   |                              |
| merchant_id                        | BIGINT UNSIGNED FK | no   | `CASCADE` on merchant delete |
| code                               | VARCHAR(50)        | no   | Unique per merchant          |
| name                               | VARCHAR(150)       | no   |                              |
| currency                           | CHAR(3)            | no   |                              |
| base_price                         | DECIMAL(12,2)      | no   |                              |
| billing_interval                   | VARCHAR(20)        | no   | Default `monthly`            |
| included_units                     | BIGINT UNSIGNED    | no   | Default 0                    |
| overage_unit_price                 | DECIMAL(12,4)      | yes  | Null means no overage charge |
| is_active                          | BOOLEAN            | no   | Default true                 |
| created_at, updated_at, deleted_at | TIMESTAMP          | yes  | Soft deletes                 |

### customers

| Column                             | Type               | Null | Notes                                                       |
| ---------------------------------- | ------------------ | ---- | ----------------------------------------------------------- |
| id                                 | BIGINT UNSIGNED PK | no   | Internal ID. Merchants reference customers by `external_id` |
| merchant_id                        | BIGINT UNSIGNED FK | no   | `CASCADE` on merchant delete                                |
| external_id                        | VARCHAR(100)       | no   | The merchant's own identifier                               |
| name                               | VARCHAR(150)       | no   |                                                             |
| email                              | VARCHAR(191)       | no   |                                                             |
| created_at, updated_at, deleted_at | TIMESTAMP          | yes  | Soft deletes                                                |

Unique `(merchant_id, external_id)`. Index `(merchant_id, email)`.

### subscriptions

| Column                 | Type               | Null | Notes                                                   |
| ---------------------- | ------------------ | ---- | ------------------------------------------------------- |
| id                     | BIGINT UNSIGNED PK | no   |                                                         |
| merchant_id            | BIGINT UNSIGNED FK | no   |                                                         |
| customer_id            | BIGINT UNSIGNED FK | no   | `RESTRICT` on delete                                    |
| status                 | VARCHAR(20)        | no   | `active` or `cancelled`                                 |
| started_at             | DATETIME(6)        | no   | Also anchors unit renewal cycles                        |
| ended_at               | DATETIME(6)        | yes  |                                                         |
| active_customer_key    | BIGINT UNSIGNED    | yes  | Generated: `customer_id` when active, else NULL. Unique |
| created_at, updated_at | TIMESTAMP          | yes  |                                                         |

Index `(merchant_id, status)`.

The unique index on `active_customer_key` allows many cancelled rows but only one active row per customer, because MySQL treats NULLs as distinct.

### subscription_plan_periods

| Column                      | Type               | Null | Notes                                                     |
| --------------------------- | ------------------ | ---- | --------------------------------------------------------- |
| id                          | BIGINT UNSIGNED PK | no   |                                                           |
| subscription_id             | BIGINT UNSIGNED FK | no   | `CASCADE` on subscription delete                          |
| plan_id                     | BIGINT UNSIGNED FK | no   | `RESTRICT`, so a plan in history cannot be hard-deleted   |
| effective_from              | DATETIME(6)        | no   |                                                           |
| effective_to                | DATETIME(6)        | yes  | NULL means the open period                                |
| currency                    | CHAR(3)            | no   | Snapshot                                                  |
| base_price_snapshot         | DECIMAL(12,2)      | no   | Snapshot                                                  |
| included_units_snapshot     | BIGINT UNSIGNED    | no   | Snapshot                                                  |
| overage_unit_price_snapshot | DECIMAL(12,4)      | yes  | Snapshot                                                  |
| open_period_key             | BIGINT UNSIGNED    | yes  | Generated: `subscription_id` when open, else NULL. Unique |
| created_at                  | DATETIME(6)        | no   | No `updated_at`; rows are append-only                     |

Constraints:

- Unique `(subscription_id, effective_from)`
- `CHECK (effective_to IS NULL OR effective_to > effective_from)`

Note: the `subscription_id` foreign key uses `RESTRICT` rather than `CASCADE`. MySQL rejects `CASCADE` on a column used by a generated column.

### usage_events

| Column      | Type               | Null | Notes                                                 |
| ----------- | ------------------ | ---- | ----------------------------------------------------- |
| id          | BIGINT UNSIGNED PK | no   | Auto-increment                                        |
| merchant_id | BIGINT UNSIGNED FK | no   |                                                       |
| event_id    | VARCHAR(64)        | no   | Caller's idempotency key. Unique per merchant         |
| customer_id | BIGINT UNSIGNED FK | no   | `RESTRICT` on delete                                  |
| metric      | VARCHAR(50)        | no   | e.g. `api_calls`, `url_validation`                    |
| quantity    | BIGINT UNSIGNED    | no   | `CHECK quantity > 0`                                  |
| occurred_at | DATETIME(6)        | no   |                                                       |
| received_at | DATETIME(6)        | no   | Default current time. Used for the aggregation cutoff |

Constraints and indexes:

- Unique `usage_events_idempotency (merchant_id, event_id)`
- Index `usage_events_merchant_occurred (merchant_id, occurred_at)`

The model blocks updates and deletes. Corrections are made by adding events.

Unit commits write here with `event_id = unit_txn_{id}` and metric `url_validation`, so invoices include validation units.

### daily_usage_aggregates

| Column                 | Type               | Null | Notes     |
| ---------------------- | ------------------ | ---- | --------- |
| id                     | BIGINT UNSIGNED PK | no   |           |
| merchant_id            | BIGINT UNSIGNED FK | no   |           |
| customer_id            | BIGINT UNSIGNED FK | no   |           |
| usage_date             | DATE               | no   | UTC day   |
| metric                 | VARCHAR(50)        | no   |           |
| total_quantity         | BIGINT UNSIGNED    | no   | Default 0 |
| event_count            | INT UNSIGNED       | no   | Default 0 |
| created_at, updated_at | TIMESTAMP          | yes  |           |

Unique `daily_usage_one_row_per_key (merchant_id, customer_id, usage_date, metric)`. Index `(merchant_id, usage_date)`.

### usage_aggregation_runs

| Column                  | Type               | Null | Notes                                       |
| ----------------------- | ------------------ | ---- | ------------------------------------------- |
| id                      | BIGINT UNSIGNED PK | no   |                                             |
| merchant_id             | BIGINT UNSIGNED FK | no   |                                             |
| usage_date              | DATE               | no   |                                             |
| cutoff_at               | DATETIME(6)        | yes  | Receive-time cutoff, reused on retry        |
| status                  | VARCHAR(20)        | no   | `pending`, `running`, `completed`, `failed` |
| attempts                | INT UNSIGNED       | no   | Default 0                                   |
| last_chunk_index        | INT UNSIGNED       | yes  |                                             |
| started_at, finished_at | DATETIME(6)        | yes  |                                             |
| error                   | TEXT               | yes  |                                             |
| created_at, updated_at  | TIMESTAMP          | yes  |                                             |

Unique `aggregation_runs_one_per_day (merchant_id, usage_date)`.

### usage_aggregation_chunks

Temporary. Rows are deleted when their run finalizes.

| Column                        | Type               | Null | Notes                                            |
| ----------------------------- | ------------------ | ---- | ------------------------------------------------ |
| id                            | BIGINT UNSIGNED PK | no   |                                                  |
| run_id                        | BIGINT UNSIGNED FK | no   | `CASCADE` on run delete                          |
| chunk_index                   | INT UNSIGNED       | no   |                                                  |
| first_event_id, last_event_id | BIGINT UNSIGNED    | no   |                                                  |
| last_occurred_at              | DATETIME(6)        | yes  | Keyset cursor for resume                         |
| event_count                   | INT UNSIGNED       | no   |                                                  |
| totals                        | JSON               | no   | `[{customer_id, metric, quantity, events}, ...]` |
| created_at                    | DATETIME(6)        | yes  |                                                  |

Unique `aggregation_chunks_one_per_index (run_id, chunk_index)`.

### invoices

| Column                 | Type               | Null | Notes                          |
| ---------------------- | ------------------ | ---- | ------------------------------ |
| id                     | BIGINT UNSIGNED PK | no   |                                |
| merchant_id            | BIGINT UNSIGNED FK | no   |                                |
| customer_id            | BIGINT UNSIGNED FK | no   | `RESTRICT`                     |
| subscription_id        | BIGINT UNSIGNED FK | no   | `RESTRICT`                     |
| invoice_number         | VARCHAR(40)        | no   | Unique                         |
| period_start           | DATE               | no   | First day of the billing month |
| period_end             | DATE               | no   | Last day of the billing month  |
| currency               | CHAR(3)            | no   |                                |
| subtotal               | DECIMAL(12,2)      | no   | Default 0                      |
| total                  | DECIMAL(12,2)      | no   | Default 0                      |
| status                 | VARCHAR(20)        | no   | `draft`, `issued`, `void`      |
| issued_at              | DATETIME(6)        | yes  |                                |
| created_at, updated_at | TIMESTAMP          | yes  |                                |

Unique `invoices_one_per_period (subscription_id, period_start)`. Index `(merchant_id, status)`.

### invoice_lines

| Column                     | Type               | Null | Notes                                                    |
| -------------------------- | ------------------ | ---- | -------------------------------------------------------- |
| id                         | BIGINT UNSIGNED PK | no   |                                                          |
| invoice_id                 | BIGINT UNSIGNED FK | no   | `CASCADE` on invoice delete                              |
| line_type                  | VARCHAR(20)        | no   | `base_fee` or `overage`                                  |
| plan_period_id             | BIGINT UNSIGNED FK | yes  | `SET NULL` if the period is removed                      |
| description                | VARCHAR(255)       | no   |                                                          |
| segment_start, segment_end | DATE               | no   |                                                          |
| units                      | BIGINT UNSIGNED    | yes  | Overage units                                            |
| unit_price                 | DECIMAL(12,4)      | yes  |                                                          |
| amount                     | DECIMAL(12,2)      | no   |                                                          |
| billing_details            | JSON               | yes  | Allowance, usage, and day counts used in the calculation |
| created_at, updated_at     | TIMESTAMP          | yes  |                                                          |

### unit_cycles

One row per subscription per renewal period.

| Column                 | Type               | Null | Notes                                                               |
| ---------------------- | ------------------ | ---- | ------------------------------------------------------------------- |
| id                     | BIGINT UNSIGNED PK | no   |                                                                     |
| merchant_id            | BIGINT UNSIGNED FK | no   | `CASCADE`                                                           |
| subscription_id        | BIGINT UNSIGNED FK | no   | `RESTRICT`                                                          |
| cycle_start            | DATE               | no   | Renewal start, anchored to the subscription's start day             |
| included_units         | INT UNSIGNED       | no   | Snapshot of the current plan's allowance, refreshed on each reserve |
| consumed_units         | INT UNSIGNED       | no   | Default 0. Unsigned: the database rejects negative values           |
| held_units             | INT UNSIGNED       | no   | Default 0. Units reserved for in-flight calls                       |
| created_at, updated_at | TIMESTAMP          | yes  |                                                                     |

Unique `unit_cycles_one_per_renewal (subscription_id, cycle_start)`.

Balance: `remaining = included_units - consumed_units - held_units`.

### unit_transactions

Every unit movement or rejection, one row each.

| Column                 | Type               | Null | Notes                                                           |
| ---------------------- | ------------------ | ---- | --------------------------------------------------------------- |
| id                     | BIGINT UNSIGNED PK | no   |                                                                 |
| merchant_id            | BIGINT UNSIGNED FK | no   | `CASCADE`                                                       |
| customer_id            | BIGINT UNSIGNED FK | no   | `RESTRICT`                                                      |
| subscription_id        | BIGINT UNSIGNED FK | yes  | `SET NULL`                                                      |
| unit_cycle_id          | BIGINT UNSIGNED FK | yes  | `SET NULL`                                                      |
| plan_code              | VARCHAR(50)        | yes  | Plan at the time of the call                                    |
| endpoint               | VARCHAR(150)       | no   | e.g. `/api/v1/customer/url-validations`                         |
| target_url             | VARCHAR(2048)      | yes  | Submitted URL. Null for rows created before this column existed |
| units                  | INT UNSIGNED       | no   | 2 for a call, 0 for a rejection                                 |
| remaining_units        | INT UNSIGNED       | yes  | Balance after the transaction                                   |
| status                 | VARCHAR(20)        | no   | `pending`, `success`, `failed`, `rejected`                      |
| error                  | VARCHAR(500)       | yes  | Reason for failure or rejection                                 |
| created_at, updated_at | TIMESTAMP          | yes  | Transaction timestamp                                           |

Indexes: `unit_tx_customer_time (customer_id, created_at)`, `unit_tx_status_time (status, created_at)`.

Status meanings:

| Status     | Units | Balance effect                               |
| ---------- | ----- | -------------------------------------------- |
| `pending`  | 2     | Held, not yet consumed                       |
| `success`  | 2     | Consumed                                     |
| `failed`   | 2     | Hold released, nothing consumed              |
| `rejected` | 0     | None (insufficient units or no subscription) |

## 3. Relationships

```
merchants 1─* users
merchants 1─* plans
merchants 1─* customers 1─* subscriptions 1─* subscription_plan_periods *─1 plans
customers 1─* usage_events
customers 1─* daily_usage_aggregates
customers 1─* invoices 1─* invoice_lines *─0..1 subscription_plan_periods
customers 1─* unit_transactions
subscriptions 1─* unit_cycles 1─* unit_transactions
merchants 1─* usage_aggregation_runs 1─* usage_aggregation_chunks
customers 0..1─1 users (portal account, via users.customer_id)
```

## 4. Deletion rules

| Parent to child                                                           | Rule     | Reason                                                     |
| ------------------------------------------------------------------------- | -------- | ---------------------------------------------------------- |
| merchant to everything tenant-owned                                       | CASCADE  | Tenant removal                                             |
| plan to plan periods                                                      | RESTRICT | History must reference a real plan                         |
| customer to usage, aggregates, invoices, subscriptions, unit transactions | RESTRICT | History is kept. Customers are soft-deleted                |
| subscription to plan periods                                              | CASCADE  | Periods belong to the subscription                         |
| subscription to unit cycles                                               | RESTRICT | Balance history is kept                                    |
| unit cycle to unit transactions                                           | SET NULL | Transaction rows survive a cycle removal                   |
| plan period to invoice lines                                              | SET NULL | Lines keep their amounts                                   |
| user to customer                                                          | SET NULL | Removing a customer removes portal access, not the account |

## 5. Why generated columns and unique indexes

MySQL treats multiple NULLs as distinct in a unique index. A generated column that is NULL when a row is inactive lets the database enforce "at most one active row" without triggers or application locks.

This is used for:

- One active subscription per customer (`active_customer_key`)
- One open plan period per subscription (`open_period_key`)

## 6. Integrity rules enforced in the database

| Rule                                     | Enforced by                                                    |
| ---------------------------------------- | -------------------------------------------------------------- |
| Duplicate usage event per merchant       | Unique `(merchant_id, event_id)`                               |
| One active subscription per customer     | Unique generated `active_customer_key`                         |
| One open plan period per subscription    | Unique generated `open_period_key`                             |
| Plan period ends after it starts         | `CHECK effective_to > effective_from`                          |
| Usage quantity is positive               | `CHECK quantity > 0`                                           |
| Held and consumed units never negative   | Unsigned columns                                               |
| Held units never exceed allowance        | Conditional `UPDATE ... WHERE consumed + held + ? <= included` |
| One invoice per subscription per month   | Unique `(subscription_id, period_start)`                       |
| One aggregation run per merchant per day | Unique `(merchant_id, usage_date)`                             |
| One chunk per run per index              | Unique `(run_id, chunk_index)`                                 |

## 7. Immutability rules enforced in the application

| Table                       | Rule                                                      | Enforced by                                    |
| --------------------------- | --------------------------------------------------------- | ---------------------------------------------- |
| `subscription_plan_periods` | Only `effective_to` may change; no deletes                | `SubscriptionPlanPeriod` model                 |
| `usage_events`              | No updates or deletes                                     | `UsageEvent` model                             |
| `unit_transactions`         | Status moves only from `pending` to `success` or `failed` | `UnitLedger` (commit and release check status) |

## 8. Scaling notes

- `usage_events` uses a narrow auto-increment primary key and a composite index for range reads. Partitioning is deferred. Adding monthly partitions later would require `occurred_at` in the unique key, which weakens idempotency.
- `daily_usage_aggregates` is the read path for closed-day reporting. The dashboard reads today from raw events only.
- Aggregation reads in 5,000-row keyset chunks, so memory use stays flat regardless of volume.
- Unit balances are a single row per cycle, so every reservation for one subscription is serialized by a row lock. That is intentional: it is the price of an exact balance. Different customers do not block each other.
````
