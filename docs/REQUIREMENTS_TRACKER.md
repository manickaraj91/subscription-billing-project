```markdown
# Requirements Tracker

Status definitions:

- **Built**: the code exists in the repository.
- **Verified**: the relevant tests pass on the developer's machine, or the manual check was observed.
- **Pending**: not yet confirmed, or waiting on an input (for example, scale numbers).

Only mark an item Verified after you have seen its test result or manual output.

## 1. Assignment requirements

### Module 1: Merchant and plan management

| #   | Requirement                        | Implementation                                                      | Test or check                          | Status       |
| --- | ---------------------------------- | ------------------------------------------------------------------- | -------------------------------------- | ------------ |
| 1.1 | Merchant management                | `Merchant` model, `merchant:create`, `POST /auth/merchant/register` | `MerchantCommandTest`, `AuthApiTest`   | Built        |
| 1.2 | Create, read, update, delete plans | `PlanService`, `PlanController`                                     | `PlanApiTest`                          | Pending: run |
| 1.3 | Plan pricing configuration         | `plans.base_price`, `overage_unit_price`                            | `PlanApiTest`                          | Pending: run |
| 1.4 | Included usage allowance           | `plans.included_units`                                              | `PlanApiTest`, `BillingCalculatorTest` | Pending: run |
| 1.5 | Overage pricing configuration      | `plans.overage_unit_price`                                          | `BillingCalculatorTest`                | Pending: run |
| 1.6 | Associate plans with merchants     | `plans.merchant_id`, `BelongsToMerchant`                            | `PlanApiTest` (tenant isolation)       | Pending: run |

### Module 2: Customer and subscription management

| #   | Requirement                  | Implementation                              | Test or check                                            | Status       |
| --- | ---------------------------- | ------------------------------------------- | -------------------------------------------------------- | ------------ |
| 2.1 | Customer management          | `CustomerService`, `CustomerController`     | `CustomerApiTest`                                        | Pending: run |
| 2.2 | Subscribe customers to plans | `SubscriptionService::subscribe`            | `SubscriptionApiTest`                                    | Pending: run |
| 2.3 | Change subscription plans    | `SubscriptionService::changePlan`           | `SubscriptionApiTest`                                    | Pending: run |
| 2.4 | Effective-dated plan history | `subscription_plan_periods`                 | `SubscriptionApiTest`, `SubscriptionPlanPeriodGuardTest` | Pending: run |
| 2.5 | Historical changes preserved | Price snapshots, model guard, `RESTRICT` FK | `test_history_keeps_old_prices...`                       | Pending: run |

### Module 3: Usage metering API

| #   | Requirement                 | Implementation                                | Test or check                           | Status                                                                               |
| --- | --------------------------- | --------------------------------------------- | --------------------------------------- | ------------------------------------------------------------------------------------ |
| 3.1 | `POST /api/v1/usage`        | `UsageController`, `UsageIngestionService`    | `UsageApiTest`                          | Verified: manual 201 and 200 replay (curl), with the rate-limiter fix applied        |
| 3.2 | Validate usage events       | `StoreUsageEventRequest`                      | `UsageApiTest` (validation cases)       | Pending: run                                                                         |
| 3.3 | Verify tenant authorization | `AuthenticateMerchantApiKey`, customer scope  | `UsageApiTest` (auth, cross-tenant)     | Pending: run                                                                         |
| 3.4 | API rate limiting           | `throttle:usage-ingest` keyed on hashed token | `test_rate_limit_*`                     | Pending: run                                                                         |
| 3.5 | Idempotency                 | Unique key and `INSERT IGNORE`                | `test_identical_replay...`, ingest race | Verified: database duplicate rejection (1062) and manual replay. Race script pending |
| 3.6 | Efficient storage           | BIGINT PK, append-only, composite index       | `EXPLAIN` review                        | Pending: Phase 9                                                                     |
| 3.7 | Design for 5M+ events       | Scale test                                    | Phase 9 scale run                       | Pending: `<PASTE>`                                                                   |

### Module 4: Usage aggregation

| #   | Requirement                       | Implementation                          | Test or check                          | Status                                          |
| --- | --------------------------------- | --------------------------------------- | -------------------------------------- | ----------------------------------------------- |
| 4.1 | Background processing with queues | `AggregateUsageDayJob`, database queue  | `UsageAggregationTest`, queue run      | Verified: three runs completed on first attempt |
| 4.2 | Chunks of 5,000                   | `usage.aggregation_chunk_size`          | `test_chunk_boundaries...`             | Pending: run                                    |
| 4.3 | Daily aggregation                 | `daily_usage_aggregates`                | `UsageAggregationTest`                 | Pending: run                                    |
| 4.4 | Retry-safe                        | Chunk uniqueness, resume cursor         | `test_resume_after_failure...`         | Pending: run                                    |
| 4.5 | No duplicate aggregation on retry | Run uniqueness, row lock, attempt guard | `test_fresh_running_run_is_skipped...` | Pending: run                                    |
| 4.6 | Query optimization                | Keyset paging, composite index          | `EXPLAIN` review                       | Pending: Phase 9                                |

### Module 5: Billing and invoices

| #   | Requirement                     | Implementation                                                 | Test or check                      | Status                                                                          |
| --- | ------------------------------- | -------------------------------------------------------------- | ---------------------------------- | ------------------------------------------------------------------------------- |
| 5.1 | Subscription base price         | `BillingCalculator`                                            | `BillingCalculatorTest`            | Pending: run                                                                    |
| 5.2 | Prorated included allowance     | `ProrationCalculator::allowance`                               | `ProrationCalculatorTest`          | Pending: run                                                                    |
| 5.3 | Usage beyond allowance          | `BillingCalculator` excess                                     | `BillingCalculatorTest`            | Pending: run                                                                    |
| 5.4 | Overage charges                 | Overage lines                                                  | `test_usage_over_the_allowance...` | Pending: run                                                                    |
| 5.5 | Decimal-based calculations      | `Money` (bcmath)                                               | `MoneyTest`                        | Verified: `Money::prorate` returned 48.39 (Tinker). Unit tests pending          |
| 5.6 | Invoices from pricing and usage | `InvoiceGenerator`, `billing:invoices`, merchant Invoices page | `InvoiceGenerationTest`            | Pending: run (last run passed 107 tests, the cross-tenant fix was then applied) |

### Module 6: Dashboard and analytics

| #   | Requirement                            | Implementation                | Test or check               | Status             |
| --- | -------------------------------------- | ----------------------------- | --------------------------- | ------------------ |
| 6.1 | Top 5 customers by current-month usage | `DashboardService`            | `test_top_customers...`     | Pending: run       |
| 6.2 | Projected overage revenue              | `DashboardService` projection | `test_projected_overage...` | Pending: run       |
| 6.3 | Current subscription plan              | `currentPlans()`              | `test_current_plans...`     | Pending: run       |
| 6.4 | Customers with more than 50% MoM drop  | `usage_drops`                 | `test_usage_drop...`        | Pending: run       |
| 6.5 | 30-day daily trend                     | `daily_trend`                 | `test_daily_trend...`       | Pending: run       |
| 6.6 | Optimized dashboard queries            | Aggregates, indexes           | Phase 9 timings             | Pending: `<PASTE>` |

### Module 7: Caching

| #   | Requirement                         | Implementation                           | Test or check                                       | Status                       |
| --- | ----------------------------------- | ---------------------------------------- | --------------------------------------------------- | ---------------------------- |
| 7.1 | Redis caching for dashboard metrics | `DashboardCache` with Redis tags         | `DashboardCacheInvalidationTest`                    | Pending: run and Redis check |
| 7.2 | Expiration                          | 1 hour TTL                               | Code review                                         | Built                        |
| 7.3 | Invalidation on relevant changes    | Listeners after commit                   | `test_cached_closed_days...`, `test_plan_change...` | Pending: run                 |
| 7.4 | No stale dashboard                  | Today read live; closed days invalidated | Manual plan-change check                            | Pending: manual check        |

### Module 8: Automated testing

| #   | Requirement                                            | Test file(s)                                                                             | Status                                                      |
| --- | ------------------------------------------------------ | ---------------------------------------------------------------------------------------- | ----------------------------------------------------------- |
| 8.1 | Merchant and plan management                           | `PlanApiTest`, `MerchantCommandTest`                                                     | Pending: run                                                |
| 8.2 | Customer subscriptions and plan changes                | `SubscriptionApiTest`, `SubscriptionPlanPeriodGuardTest`                                 | Pending: run                                                |
| 8.3 | Usage API validation, auth, idempotency, rate limiting | `UsageApiTest`                                                                           | Verified: `UsageApiTest` passed                             |
| 8.4 | Usage aggregation and retry safety                     | `UsageAggregationTest`                                                                   | Pending: run                                                |
| 8.5 | Billing calculations and invoice generation            | `MoneyTest`, `ProrationCalculatorTest`, `BillingCalculatorTest`, `InvoiceGenerationTest` | Pending: run                                                |
| 8.6 | Dashboard metrics                                      | `DashboardMetricsTest`, `DashboardCacheInvalidationTest`                                 | Pending: last run 8 of 9 passed, then fixture fixes applied |
| 8.7 | Concurrency and idempotency                            | `scripts/run-ingest-race.sh`, `scripts/run-plan-race.sh`                                 | Pending: run three times each                               |
| 8.8 | Edge cases and failure scenarios                       | Failure-path tests across the suites                                                     | Pending: run                                                |

### Technical expectations

| Item                                | Implementation                                               | Status                                                         |
| ----------------------------------- | ------------------------------------------------------------ | -------------------------------------------------------------- |
| Laravel MVC                         | Controllers, models, resources                               | Built                                                          |
| Form Request validation             | All write endpoints                                          | Built                                                          |
| Service classes for business logic  | `services/`                                                  | Built                                                          |
| Database migrations                 | Migrations 000001 to 000017                                  | Verified: migrations run; `migrate:status` pending final check |
| API routes                          | `routes/api.php`                                             | Built                                                          |
| Queue jobs                          | `AggregateUsageDayJob`                                       | Verified: queue run completed                                  |
| Events and listeners                | `SubscriptionPlanChanged`, `UsageAggregationCompleted`       | Built                                                          |
| Middleware for tenant authorization | `AuthenticateMerchantApiKey`, `EnsureRole`, `BindUserTenant` | Verified: merchant binding works for API key                   |
| Redis caching                       | `DashboardCache`                                             | Pending: Redis check                                           |
| Exception handling                  | `BusinessException`, JSON rendering                          | Built                                                          |
| Idempotency constraints             | Unique indexes                                               | Verified: duplicate rejected by database                       |
| Safe transaction handling           | Row locks in services                                        | Built                                                          |

## 2. Additional features beyond the brief

| Feature                             | Implementation                                        | Test                                                  | Status                                |
| ----------------------------------- | ----------------------------------------------------- | ----------------------------------------------------- | ------------------------------------- |
| Merchant and customer sign-in       | Sanctum, role middleware, portal accounts             | `AuthApiTest`                                         | Pending: run                          |
| Customer dashboard and invoice view | `CustomerOverviewService`, `CustomerPortalController` | Manual                                                | Pending: manual check                 |
| Merchant invoice generation page    | `InvoiceController::generate`                         | Manual                                                | Pending: manual check                 |
| URL validation metered in units     | `UnitLedger`, `UrlValidationService`                  | `UrlValidationUnitsTest`                              | Built: test file created, not yet run |
| Unit transaction history with URL   | `unit_transactions.target_url`                        | `test_history_lists_the_successful_call_with_its_url` | Pending: run                          |
| Renewal cycles                      | `UnitLedger::cycleStart`                              | `test_renewal_cycle_is_anchored...`                   | Pending: run                          |
| Stale hold release                  | `units:release-stale`                                 | Manual                                                | Verified: command runs, reports 0     |
| React frontend                      | `frontend/`                                           | `npm run build`                                       | Pending: build check                  |
| Merchant Usage page including today | `MerchantOverviewController::usage`                   | Manual                                                | Pending: manual check                 |

## 3. Known gaps against the brief

| Gap                                                                 | Impact                                                                      | Plan                              |
| ------------------------------------------------------------------- | --------------------------------------------------------------------------- | --------------------------------- |
| Dashboard is a JSON endpoint plus a React page, not server-rendered | Low: the brief says "implement a dashboard" and the React page satisfies it | Document in the walkthrough       |
| Invoice generation has no scheduled run                             | Medium: invoices require a manual or command trigger                        | Add a scheduled command if needed |
| Usage pooled across metrics                                         | Low for the brief, which has one allowance per plan                         | Document as a trade-off           |
| Events older than 3 days are not aggregated automatically           | Low: manual `--date` covers it                                              | Document in README                |
| Crash between validator success and commit gives one free check     | Low                                                                         | Document as a known limit         |
| Validator `valid: false` is charged                                 | Product decision                                                            | Confirm with the owner            |

## 4. Deliverables

| #   | Deliverable                            | Status                                                |
| --- | -------------------------------------- | ----------------------------------------------------- |
| D1  | Complete Laravel application           | Built                                                 |
| D2  | README with setup and run instructions | Built: placeholders remain for test and scale results |
| D3  | Architecture documentation             | Built (`docs/ARCHITECTURE.md`)                        |
| D4  | Database schema documentation          | Built (`docs/DATABASE_SCHEMA.md`)                     |
| D5  | AI prompt log                          | Built: exact prompts must replace the summaries       |
| D6  | Private GitHub repository              | Pending                                               |
| D7  | Narrated 5 to 10 minute walkthrough    | Pending                                               |

## 5. Open items before submission

1. Run the full test suite and record the summary in the README.
2. Run the race scripts three times each and record outputs.
3. Run the scale generation, aggregation timing, raw-versus-aggregated check, and dashboard timing. Record the hardware.
4. Run `npm run build` in `frontend/`.
5. Replace all `<PASTE>` placeholders in the README and this tracker.
6. Rotate the merchant API key that was shared in chat, and any password shared in chat.
7. Confirm the validator `valid: false` charging rule with the product owner.
8. Replace the prompt log summaries with exact prompts.
9. Confirm `.gitignore` excludes `.env`, `.env.testing`, and `/vendor`, then run `git grep` for `sb_live_` before the first push.
```
