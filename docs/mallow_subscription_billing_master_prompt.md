

## Multi-Tenant Subscription Billing, Usage Metering & URL Validation Unit Management System

## 1. Project Overview

Build a scalable, secure, production-quality **Multi-Tenant Subscription
Billing and Usage Metering System** using Laravel.

The system must allow merchants to manage subscription plans, customers,
subscriptions, API usage, unit balances, billing, invoices, and
analytics.

The platform must also integrate a subscription-based unit management
system for a URL Validation API.

The project must demonstrate professional Laravel development practices,
database design, scalability, security, automated testing, and clean
architecture.

**Assignment time limit: 3 days.**

AI-assisted development is encouraged. Maintain a chronological record
of AI prompts used during development.

------------------------------------------------------------------------

## 2. Development Environment

My development environment:

-   OS: Windows
-   PHP: 8.3.30
-   Laravel: Not installed yet
-   Database: MySQL 8
-   Composer: Installed
-   IDE: Visual Studio Code
-   Development: Local machine

Use Laravel 12 and PHP 8.3+.

Recommended technologies:

-   Laravel 12
-   PHP 8.3+
-   MySQL 8
-   Redis for caching, queues, and rate limiting
-   Laravel Sanctum for API authentication
-   Laravel Queue and Scheduler
-   Eloquent ORM
-   REST APIs
-   PHPUnit or Pest
-   Vue 3 with Inertia.js or Blade for frontend

Avoid unnecessary packages and dependencies.

------------------------------------------------------------------------

## 3. Main Business Hierarchy

Implement a multi-tenant architecture with the following hierarchy:

``` text
Platform
|
|--- Platform Administrator
|    |
|    |--- Merchant 1
|    |    |--- Plans
|    |    |--- Customers
|    |    |--- Subscriptions
|    |    |--- Usage Events
|    |    |--- Unit Transactions
|    |    |--- Invoices
|    |
|    |--- Merchant 2
|         |--- Plans
|         |--- Customers
|         |--- Subscriptions
|         |--- Usage Events
|         |--- Unit Transactions
|         |--- Invoices
|
|--- Global Customer Accounts
```

A customer must be able to register once and discover subscription plans
from multiple merchants.

Customers must not need a merchant-specific registration URL.

Customers must be able to subscribe to eligible merchant plans.

Each merchant must only access its own customers, subscriptions, usage,
transactions, and invoices.

Platform administrators must be able to manage merchants globally.

------------------------------------------------------------------------

## 4. Functional Modules

### Module 1 -- Merchant Management

Implement:

-   Merchant creation.
-   Merchant listing.
-   Merchant details.
-   Merchant update.
-   Merchant deletion.
-   Merchant activation/deactivation.
-   Merchant-specific API credentials.
-   Merchant-specific plans.
-   Merchant dashboard.

Platform administrators manage merchants.

Enforce tenant isolation across all merchant resources.

### Module 2 -- Subscription Plan Management

Each merchant can create and manage multiple subscription plans.

Plan fields:

-   ID
-   Merchant ID
-   Plan name
-   Description
-   Base price
-   Billing cycle
-   Included units
-   Overage rate per unit
-   Status
-   Created at
-   Updated at

Support:

-   Create plan.
-   View plans.
-   Update plan.
-   Delete plan when safe.
-   Activate/deactivate plans.
-   Monthly and yearly billing cycles.
-   Plan pricing configuration.
-   Included usage allowances.
-   Overage pricing.

Do not allow historical invoices or subscriptions to change when a plan
is edited.

Preserve pricing snapshots for existing subscriptions.

### Module 3 -- Global Customer Management

Implement global customer registration and authentication.

Customer fields:

-   ID
-   Name
-   Email
-   Password
-   Status
-   Created at
-   Updated at

Requirements:

-   Customer registration.
-   Customer login.
-   Customer profile.
-   Customer account management.
-   Customer plan discovery.
-   View available plans across merchants.
-   Subscribe to merchant plans.
-   View active subscriptions.
-   View usage balance.
-   View usage history.
-   View transaction history.
-   View invoices.
-   Change subscription plans where permitted.

A customer can have subscriptions with different merchants.

Use proper authorization to prevent customers from accessing other
customers' information.

### Module 4 -- Subscription Management

Implement:

-   Customer subscription creation.
-   Subscription activation.
-   Subscription cancellation.
-   Subscription renewal.
-   Subscription plan changes.
-   Subscription expiration.
-   Subscription status management.
-   Effective-dated subscription history.

Each subscription should maintain:

-   Customer ID
-   Merchant ID
-   Plan ID
-   Start date
-   End date
-   Billing cycle
-   Current cycle start
-   Current cycle end
-   Allocated units
-   Used units
-   Remaining units
-   Subscription status

Maintain subscription plan history in a separate table.

When a customer changes plans:

-   Preserve the previous subscription history.
-   Record old plan and new plan.
-   Record effective date.
-   Preserve historical pricing.
-   Define how remaining units are handled.
-   Apply the new plan's allowance according to the documented
    upgrade/downgrade policy.
-   Never modify previously generated invoices.

Handle plan changes safely during an active billing cycle.

------------------------------------------------------------------------

## 5. URL Validation API -- Subscription Unit Management

This is a critical business requirement.

Integrate a subscription-based unit management system with the URL
Validation API.

### 5.1 Subscription Plans

Implement these example plans:

  Plan       Allocated Units   Maximum API Calls
  -------- ----------------- -------------------
  Plan A               1,000                 500
  Plan B                 500                 250

Each successful URL Validation API call consumes exactly 2 units.

Therefore:

-   Plan A: 1,000 units = 500 successful calls.
-   Plan B: 500 units = 250 successful calls.

These values must be configurable through merchant subscription plans
rather than hardcoded throughout the application.

### 5.2 Unit Deduction Rules

1.  Every successful URL Validation API call deducts 2 units.
2.  Before executing the URL Validation API, verify the authenticated
    customer's active subscription and available units.
3.  If fewer than 2 units remain, do not execute the URL Validation API.
4.  Return an insufficient-balance response.
5.  Deduct units only when the URL Validation API completes
    successfully.
6.  If URL validation fails, deduct zero units.
7.  If the API returns an error or server failure, deduct zero units.
8.  Maintain an accurate remaining balance.
9.  Prevent usage beyond the subscribed allowance.
10. Record every successful deduction in transaction history.
11. Handle simultaneous API requests safely.
12. Allocate or reset units according to the subscription renewal cycle.

### 5.3 Expected API Workflow

1.  Receive a URL Validation API request.
2.  Authenticate the customer.
3.  Identify the customer's active subscription.
4.  Retrieve the subscription's available balance.
5.  Check whether at least 2 units are available.
6.  If insufficient, return an error without triggering URL validation.
7.  If sufficient, safely reserve capacity for the request.
8.  Execute the URL Validation API.
9.  If validation succeeds, finalize the reservation and deduct 2 units.
10. If validation fails, release the reservation without deducting
    units.
11. Update the available balance.
12. Create an immutable unit transaction record.
13. Return the validation result and updated balance.

**Important concurrency requirement:**

Do not implement a simple check-then-deduct approach.

Two simultaneous requests could otherwise both see the same balance and
exceed the subscription limit.

Use a concurrency-safe reservation mechanism.

Recommended approach:

-   Lock the subscription balance row using database transactions and
    `lockForUpdate()`.
-   Maintain reserved units or pending usage reservations.
-   Ensure available balance accounts for pending reservations.
-   Reserve 2 units before calling the external validation service.
-   Release the reservation on failure.
-   Finalize the deduction only after successful validation.
-   Use idempotency keys to prevent duplicate processing.
-   Handle reservation expiration and recovery for interrupted requests.

Do not hold a database transaction open while making a slow external API
call.

Use short transactions for reservation and finalization.

Ensure that a request cannot deduct units twice.

### 5.4 Unit Transaction History

Create an immutable transaction history.

Each transaction should contain:

-   Transaction ID
-   Customer ID
-   Merchant ID
-   Subscription ID
-   Subscription plan ID
-   API endpoint
-   API request identifier
-   Idempotency key
-   Units deducted
-   Balance before
-   Balance after
-   Transaction status
-   Failure reason
-   Transaction timestamp

Possible transaction statuses:

-   pending
-   reserved
-   success
-   failed
-   released
-   refunded

Store successful deductions permanently.

Never delete or overwrite historical financial or usage transactions.

### 5.5 Expected API Responses

**Successful API execution**

HTTP 200

``` json
{
  "status": "success",
  "message": "URL validation completed successfully.",
  "data": {
    "units_deducted": 2,
    "remaining_units": 998,
    "validation_result": {}
  }
}
```

**Insufficient balance**

HTTP 402

``` json
{
  "status": "failed",
  "message": "Insufficient units. Please upgrade or renew your subscription.",
  "data": {
    "units_deducted": 0,
    "remaining_units": 1,
    "api_executed": false
  }
}
```

**URL Validation API failure**

Return an appropriate 5xx or upstream error response.

``` json
{
  "status": "failed",
  "message": "URL validation failed.",
  "data": {
    "units_deducted": 0,
    "remaining_units": 1000
  }
}
```

The remaining balance must remain unchanged after failed validation.

### 5.6 Renewal and Unit Allocation

At each subscription renewal:

-   Identify subscriptions due for renewal.
-   Allocate the new plan allowance.
-   Reset the usage counter for the new cycle.
-   Preserve previous cycle usage history.
-   Preserve all transaction records.
-   Update the subscription billing period.
-   Prevent duplicate unit allocation.
-   Handle failed renewal payments according to subscription status.

Use Laravel Scheduler and queued jobs.

------------------------------------------------------------------------

## 6. Usage Metering API

Implement:

`POST /api/usage`

Requirements:

-   Validate incoming usage events.
-   Authenticate the customer or authorized merchant API client.
-   Verify tenant authorization.
-   Verify subscription status.
-   Validate API endpoint and usage quantity.
-   Implement rate limiting.
-   Implement idempotency.
-   Store usage events efficiently.
-   Prevent duplicate usage.
-   Record timestamps.
-   Associate usage with the correct subscription and billing cycle.

The system must be designed to support more than 5 million usage events.

Use database indexes and efficient queries.

Do not load all usage events into memory.

------------------------------------------------------------------------

## 7. Usage Aggregation

Implement background processing with Laravel queues.

Requirements:

-   Process usage events in chunks of 5,000.
-   Generate daily usage aggregates.
-   Support retry-safe jobs.
-   Prevent duplicate aggregation.
-   Use database transactions where appropriate.
-   Avoid unnecessary database queries.
-   Support large data volumes.
-   Track processing status and failures.

Create appropriate aggregate tables.

Use unique constraints to prevent duplicate daily aggregation.

Aggregation jobs must be idempotent.

------------------------------------------------------------------------

## 8. Billing Engine and Invoice Generation

Implement automatic billing.

Billing calculations must include:

1.  Subscription base price.
2.  Included usage allowance.
3.  Prorated included usage allowance.
4.  Usage beyond included allowance.
5.  Overage charges.
6.  Subscription plan changes.
7.  Billing cycle dates.
8.  Accurate decimal financial calculations.

Formula:

``` text
Overage Units = MAX(0, Total Usage - Included Units)

Overage Amount = Overage Units × Overage Rate

Invoice Total = Base Price + Overage Amount
```

Apply the appropriate prorated pricing and allowance rules when
subscriptions change mid-cycle.

Requirements:

-   Never use floating-point arithmetic for financial calculations.
-   Use MySQL DECIMAL columns.
-   Use integer minor currency units or a decimal-safe calculation
    strategy.
-   Store invoice line-item snapshots.
-   Generate invoices at billing cycle completion.
-   Prevent duplicate invoice generation.
-   Maintain invoice status and payment status.
-   Support failed invoice generation retries.
-   Preserve historical invoice data.

Unit consumption and monetary overage billing must be clearly separated.

Do not charge twice for the same usage.

------------------------------------------------------------------------

## 9. Dashboard and Analytics

Create a merchant dashboard with the following metrics:

1.  Top five customers by current-month usage.
2.  Projected overage revenue.
3.  Current subscription plan for each customer.
4.  Customers experiencing more than 50% month-over-month usage drops.
5.  Daily usage trend for the last 30 days.

Also show:

-   Total customers.
-   Active subscriptions.
-   Total API calls.
-   Total units consumed.
-   Remaining units.
-   Subscription revenue.
-   Pending invoices.
-   Failed API requests.

Create a customer dashboard displaying:

-   Active subscription.
-   Current plan.
-   Allocated units.
-   Used units.
-   Reserved units.
-   Available units.
-   Remaining API calls.
-   Current billing period.
-   Usage history.
-   Unit transaction history.
-   Invoices.

Remaining API calls should be calculated as:

``` text
Available API Calls = FLOOR(Available Units / 2)
```

Dashboard queries must use aggregation tables and appropriate indexes.

------------------------------------------------------------------------

## 10. Redis Caching

Implement Redis caching for dashboard metrics and frequently accessed
plan information.

Requirements:

-   Cache frequently accessed metrics.
-   Define appropriate expiration times.
-   Invalidate or refresh caches when relevant data changes.
-   Prevent stale dashboard information.
-   Cache plan pricing where appropriate.
-   Invalidate cached pricing when plans are updated.
-   Handle Redis unavailability gracefully.

Do not use cached balances as the authoritative source for unit
deductions.

The database must remain the source of truth for subscription balances.

------------------------------------------------------------------------

## 11. Database Architecture

Design normalized database tables with appropriate indexes and
constraints.

Expected tables include:

1.  users
2.  merchants
3.  merchant_api_keys
4.  plans
5.  customers
6.  subscriptions
7.  subscription_histories
8.  subscription_cycles
9.  usage_events
10. daily_usage_aggregates
11. usage_reservations
12. unit_transactions
13. invoices
14. invoice_items
15. payments
16. idempotency_keys

You may introduce additional tables when justified.

Requirements:

-   Proper foreign keys.
-   Unique constraints.
-   Appropriate indexes.
-   Efficient relationships.
-   Tenant isolation.
-   Transaction safety.
-   Idempotency constraints.
-   Scalable usage-event storage.
-   Efficient balance management.
-   Historical pricing snapshots.

Explain why every table is required.

Avoid unnecessary denormalization.

Evaluate partitioning or archival strategies for large usage-event
tables.

Document the final schema and relationships before implementation.

------------------------------------------------------------------------

## 12. Laravel Architecture and Coding Standards

Follow professional Laravel development practices.

Use:

-   MVC architecture.
-   Eloquent models and relationships.
-   Controllers.
-   Form Request validation.
-   Service classes for business logic.
-   Middleware for tenant authorization.
-   Laravel Sanctum.
-   Database migrations.
-   Seeders and factories.
-   Queue jobs.
-   Events and listeners where appropriate.
-   Redis caching.
-   Exception handling.
-   API Resources.
-   Policies and Gates.
-   Database transactions.

Suggested service classes:

-   MerchantService
-   PlanService
-   CustomerService
-   SubscriptionService
-   SubscriptionChangeService
-   UsageMeteringService
-   UnitBalanceService
-   UsageReservationService
-   UrlValidationService
-   UsageAggregationService
-   BillingService
-   InvoiceService
-   DashboardService

Do not put complex business logic inside controllers.

Keep URL validation execution separate from unit accounting.

------------------------------------------------------------------------

## 13. API Endpoints

Design RESTful API endpoints.

Suggested endpoints:

### Authentication

-   `POST /api/register`
-   `POST /api/login`
-   `POST /api/logout`
-   `GET /api/profile`

### Merchant Management

-   `GET /api/admin/merchants`
-   `POST /api/admin/merchants`
-   `GET /api/admin/merchants/{id}`
-   `PUT /api/admin/merchants/{id}`
-   `DELETE /api/admin/merchants/{id}`

### Plan Management

-   `GET /api/merchants/{merchant}/plans`
-   `POST /api/merchants/{merchant}/plans`
-   `GET /api/plans/{plan}`
-   `PUT /api/plans/{plan}`
-   `DELETE /api/plans/{plan}`

### Customer Management

-   `GET /api/customers`
-   `POST /api/customers`
-   `GET /api/customers/{customer}`
-   `PUT /api/customers/{customer}`

### Subscription Management

-   `GET /api/subscriptions`
-   `POST /api/subscriptions`
-   `GET /api/subscriptions/{subscription}`
-   `POST /api/subscriptions/{subscription}/change-plan`
-   `POST /api/subscriptions/{subscription}/cancel`

### URL Validation

-   `POST /api/url-validation`

### Usage Metering

-   `POST /api/usage`
-   `GET /api/usage`
-   `GET /api/usage/summary`

### Unit Balance

-   `GET /api/customer/balance`
-   `GET /api/customer/unit-transactions`

### Billing

-   `GET /api/invoices`
-   `GET /api/invoices/{invoice}`
-   `POST /api/invoices/{invoice}/payment`

### Dashboard

-   `GET /api/merchant/dashboard`
-   `GET /api/customer/dashboard`

Adjust endpoints when needed, but document the final API design.

------------------------------------------------------------------------

## 14. Automated Testing

Use PHPUnit or Pest.

Write unit and feature tests for:

### Merchant and Plan Management

-   Merchant CRUD.
-   Plan CRUD.
-   Plan pricing.
-   Tenant isolation.

### Customer and Subscription Management

-   Customer registration.
-   Subscription creation.
-   Plan changes.
-   Subscription history.
-   Subscription renewal.
-   Subscription cancellation.

### URL Validation and Unit Management

-   Successful API call deducts exactly 2 units.
-   Insufficient balance prevents API execution.
-   Failed URL validation deducts zero units.
-   External API timeout deducts zero units.
-   Server errors deduct zero units.
-   Remaining balance is accurate.
-   Concurrent requests cannot exceed available units.
-   Duplicate idempotency keys do not cause duplicate deductions.
-   Reservation failures are handled safely.
-   Interrupted reservations can be recovered.

### Usage Metering

-   API validation.
-   Authentication.
-   Tenant authorization.
-   Rate limiting.
-   Idempotency.
-   Large usage volumes.

### Aggregation

-   Chunk processing.
-   Retry safety.
-   Duplicate prevention.
-   Aggregation accuracy.

### Billing

-   Base price calculation.
-   Overage calculation.
-   Proration.
-   Plan changes.
-   Decimal accuracy.
-   Duplicate invoice prevention.

### Dashboard

-   Top five customers.
-   Projected overage revenue.
-   Month-over-month usage drops.
-   Daily usage trends.
-   Cache invalidation.

Include edge cases, concurrency tests, and failure scenarios.

------------------------------------------------------------------------

## 15. Three-Day Development Strategy

Organize development around the three-day deadline.

### Day 1 -- Foundation and Core Architecture

-   Environment setup.
-   Laravel installation.
-   MySQL configuration.
-   Requirement analysis.
-   Architecture documentation.
-   Database design.
-   Migrations and models.
-   Merchant management.
-   Plan management.
-   Customer registration.
-   Subscription management.
-   Subscription history.

### Day 2 -- Usage Metering and Billing

-   URL Validation API integration.
-   Unit balance management.
-   Usage API.
-   Idempotency.
-   Atomic unit reservation and deduction.
-   Transaction history.
-   Queue jobs.
-   Daily aggregation.
-   Billing engine.
-   Invoice generation.
-   Subscription renewal.

### Day 3 -- Dashboard, Testing and Submission

-   Merchant dashboard.
-   Customer dashboard.
-   Redis caching.
-   Automated tests.
-   Concurrency testing.
-   Performance optimization.
-   Documentation.
-   AI prompt log.
-   GitHub repository.
-   Project walkthrough.

Prioritize functional correctness, security, and test coverage over
unnecessary features.

------------------------------------------------------------------------

## 16. Documentation and Submission Requirements

Prepare:

1.  Complete Laravel application.
2.  README.md with installation instructions.
3.  ARCHITECTURE.md.
4.  DATABASE_SCHEMA.md.
5.  API_DOCUMENTATION.md.
6.  AI_PROMPT_LOG.md.
7.  Automated test suite.
8.  Seeders and sample data.
9.  Private GitHub repository.
10. Narrated 5--10 minute project walkthrough.

The README must include:

-   PHP requirements.
-   Composer installation.
-   Environment configuration.
-   Database setup.
-   Migration commands.
-   Seeder commands.
-   Redis configuration.
-   Queue worker commands.
-   Scheduler configuration.
-   Test execution.
-   API examples.
-   Sample login credentials for local development.

Maintain chronological AI prompt documentation.

------------------------------------------------------------------------

## 17. Strict Development Instructions

Follow these instructions throughout the project:

1.  Work one phase at a time.
2.  Never generate the entire application in one response.
3.  Always analyze requirements before implementation.
4.  Provide exact Windows PowerShell or CMD commands.
5.  Mention exact file paths for every file created or modified.
6.  Provide complete working code when implementation is required.
7.  Explain important logic in simple English.
8.  Explain complex concepts step by step.
9.  Follow Laravel best practices.
10. Avoid unnecessary dependencies.
11. Write tests alongside each major module.
12. Maintain completed and pending requirement tracking.
13. Ensure the implementation can be explained during a technical
    interview.
14. Maintain project documentation throughout development.
15. Identify security and scalability risks.
16. Never assume a command succeeded without verification.
17. Do not move to the next major phase without my confirmation.
18. Do not start business-module coding before architecture approval.
19. Do not introduce hardcoded subscription balances or plan allowances.
20. Never compromise unit balance consistency under concurrent requests.
21. Never deduct units for unsuccessful URL validation.
22. Never allow customers to consume units beyond their active
    subscription allowance.

For every implementation step, provide:

-   Objective.
-   Files to create or modify.
-   Exact commands.
-   Complete code.
-   Explanation.
-   How to test.
-   Expected output.
-   Common errors and solutions.
-   Completion checklist.

------------------------------------------------------------------------

## 18. Phase-Based Implementation Workflow

### Phase 1 -- Environment and Laravel Setup

-   Verify PHP 8.3.30.
-   Verify PHP configuration.
-   Enable OpenSSL.
-   Verify Composer.
-   Resolve Composer compatibility and deprecation warnings.
-   Create Laravel project named `subscription-billing`.
-   Configure MySQL.
-   Configure `.env`.
-   Verify database connectivity.
-   Run Laravel migrations.
-   Verify the application works.
-   Configure VS Code.

### Phase 2 -- Requirement Analysis and Architecture

Before writing business-module code:

-   Analyze all requirements.
-   Identify application modules.
-   Define user roles and permissions.
-   Design the database schema.
-   Define table relationships.
-   Design API endpoints.
-   Define service-layer architecture.
-   Plan tenant authorization.
-   Design unit reservation and deduction workflow.
-   Plan queue processing.
-   Plan billing calculations.
-   Plan Redis caching.
-   Define the testing strategy.

Present the complete architecture for review and approval.

### Phase 3 -- Database Implementation

-   Create migrations.
-   Create models.
-   Define relationships.
-   Add indexes.
-   Add constraints.
-   Create seeders.
-   Create factories.
-   Verify database integrity.

Explain each table and relationship.

### Phase 4 -- Core Backend Development

Implement individually:

-   Merchant management.
-   Plan management.
-   Customer management.
-   Subscription management.
-   Subscription history.

Test each module before moving forward.

### Phase 5 -- Usage Metering and Unit Management

Implement:

-   URL Validation API integration.
-   Authentication.
-   Tenant authorization.
-   Subscription verification.
-   Balance checking.
-   Atomic unit reservation.
-   Successful deduction.
-   Failure handling.
-   Transaction history.
-   Idempotency.
-   Rate limiting.

### Phase 6 -- Background Processing

Implement:

-   Laravel queues.
-   Chunk processing of 5,000 events.
-   Daily aggregation.
-   Retry-safe jobs.
-   Failure handling.
-   Recovery of abandoned reservations.

### Phase 7 -- Billing Engine

Implement:

-   Subscription pricing.
-   Prorated allowances.
-   Overage calculations.
-   Decimal-safe calculations.
-   Invoice generation.
-   Renewal handling.
-   Historical invoice snapshots.

### Phase 8 -- Dashboard and Redis

Implement:

-   All five required dashboard metrics.
-   Customer unit balance dashboard.
-   Usage history.
-   Transaction history.
-   Redis caching.
-   Cache invalidation.

### Phase 9 -- Testing and Optimization

Implement:

-   Unit tests.
-   Feature tests.
-   API tests.
-   Tenant isolation tests.
-   Concurrency tests.
-   Idempotency tests.
-   Billing tests.
-   Large-volume tests.
-   Database optimization.
-   Error handling.

### Phase 10 -- Documentation and Submission

Prepare:

-   README.
-   Architecture documentation.
-   Database schema.
-   API documentation.
-   AI prompt log.
-   Private GitHub repository.
-   Project walkthrough.

------------------------------------------------------------------------

## 19. FIRST TASK -- Start Immediately

Start with **Phase 1: Environment and Laravel Project Setup**.

My PHP 8.3.30 is already installed, but Composer previously reported
that the OpenSSL extension was unavailable.

First, guide me through:

1.  Verify PHP version.
2.  Identify the active php.ini file.
3.  Verify whether OpenSSL is enabled.
4.  Enable OpenSSL if necessary.
5.  Verify OpenSSL using PHP.
6.  Verify Composer.
7.  Investigate and resolve Composer compatibility/deprecation warnings.
8.  Create Laravel 12 project named `subscription-billing`.
9.  Configure MySQL database.
10. Configure `.env`.
11. Verify Laravel-to-MySQL connectivity.
12. Run migrations.
13. Verify the Laravel application works locally.

Provide exact Windows PowerShell commands.

Do not blindly modify configuration files. First inspect the existing
PHP and Composer configuration.

After successful Phase 1 completion, move to Phase 2 and present the
complete system architecture and database design.

**IMPORTANT: Do not implement any business modules until I review and
approve the architecture.**

------------------------------------------------------------------------

## 20. Final Success Criteria

The project is considered complete only when:

-   Merchants can manage their subscription plans.
-   Customers can register globally.
-   Customers can discover plans across merchants.
-   Customers can subscribe and change plans.
-   Subscription history is preserved.
-   Each successful URL Validation API call deducts exactly 2 units.
-   Failed API calls deduct zero units.
-   Insufficient balance prevents API execution.
-   Concurrent requests cannot exceed available units.
-   Every deduction is recorded.
-   Subscription renewals allocate units correctly.
-   Usage aggregation is retry-safe.
-   Invoices are generated accurately.
-   Billing uses decimal-safe financial calculations.
-   Dashboard metrics work correctly.
-   Redis caching is implemented safely.
-   Tenant data is isolated.
-   Automated tests pass.
-   Documentation is complete.
-   The application can be installed and executed locally.

**Begin with Phase 1 only. Explain each step, provide exact commands,
and wait for my confirmation before proceeding to the next major
phase.**
