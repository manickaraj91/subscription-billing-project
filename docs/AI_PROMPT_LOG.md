# AI Usage Analysis and Prompt Log

This covers the development conversation with Claude, from project setup through the current state. Replace the paraphrased prompts with your exact wording before submitting, because the assignment asks for the actual prompts.

## 1. Chronological prompt log

| #   | Date       | Phase / area      | Prompt (summary)                                                                                                 | Outcome                                                                                                                           |
| --- | ---------- | ----------------- | ---------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| 1   | 2026-12-24 | Phase 1           | Set up Laravel environment on Windows: PHP 8.3, OpenSSL, Composer, MySQL                                         | Step-by-step commands. Later revealed the machine was Ubuntu, so Windows commands were partly unusable.                           |
| 2   | 2026-12-24 | Phase 2           | "Start next". Requested architecture and DB design, no code                                                      | Design with 7 decisions. Refinements made to the design.                                                                          |
| 3   | 2026-12-24 | Phase 3           | "Start". Migrations, models, factories, seeders                                                                  | 12 migrations, model guards. First migration failed on `ON DELETE CASCADE` with a generated column. Fixed to `RESTRICT`.          |
| 4   | 2026-12-24 | Phase 4           | "Next". Plans, customers, subscriptions                                                                          | Services, Form Requests, tests. Test harness later changed in Phase 5.                                                            |
| 5   | 2026-12-24 | Phase 5           | "Start". Usage API, API key auth, rate limit                                                                     | Middleware, idempotent ingest. Rate limiter ran before merchant binding and returned 500. Fixed by keying on a hashed token.      |
| 6   | 2026-12-24 | Phase 6           | "Move next". Chunked aggregation                                                                                 | Keyset chunks, resume cursor, cutoff. Command had to be replaced because the local copy was the Phase 6 version.                  |
| 7   | 2026-12-25 | Phase 7           | "Resume". Billing engine with bcmath                                                                             | Per-segment proration. Corrected a Phase 2 example. Test fix needed for a cross-tenant case.                                      |
| 8   | 2026-12-25 | Phase 8           | "Next". Dashboard, Redis cache, listeners                                                                        | Five metrics, tag cache. Several test failures from fixture setup (duplicate plan codes, ambiguous `merchant_id` in a raw query). |
| 9   | 2026-12-25 | Phase 9           | "Start". Race scripts, 5M-event scale test                                                                       | PowerShell scripts rewritten to bash. Scale SQL had a heredoc paste problem.                                                      |
| 10  | 2026-12-25 | Phase 10          | "Yed". README, docs, submission checklist                                                                        | Docs written with `<PASTE>` placeholders. Status rules: Built vs Verified.                                                        |
| 11  | 2026-12-25 | Phase 11          | Dashboard question, then "React frontend with auth for customers and merchants"                                  | Sanctum tokens, role middleware, portal accounts, merchant signup.                                                                |
| 12  | 2026-12-25 | Frontend          | "full app code", then the usage, subscriptions, and invoices requests                                            | React app with sidebar, pages, shared customer overview, invoice generation.                                                      |
| 13  | 2026-12-25 | Tooling           | Export the code to PDF                                                                                           | Browser-based headless export script.                                                                                             |
| 14  | 2026-12-25 | Debugging         | Migration FK error, Tinker checks, merchant and API key creation, curl tests                                     | Fixed migration, verified idempotency and immutability guards, found the rate-limiter bug.                                        |
| 15  | 2026-12-25 | Debugging         | Test failures, bash race scripts, README for Ubuntu                                                              | Test fixes, bash conversion, Ubuntu README.                                                                                       |
| 16  | 2026-12-25 | Customer features | Customer dashboard, invoices, image-edit feature                                                                 | Image-edit feature built, then removed.                                                                                           |
| 17  | 2026-12-25 | Pivot             | Replace image edit with URL validation under a 2-unit-per-call rule                                              | Unit ledger with reserve, commit, release; transaction history; renewal cycles.                                                   |
| 18  | 2026-12-25 | Debugging         | Provider not found, missing tables, division by zero, placeholder URLs, Forbidden, 405, same-browser login clash | Each traced from logs and fixed. Session storage split by role.                                                                   |
| 19  | 2026-12-25 | UI                | "front ui poor need to improve"                                                                                  | Sidebar layout, design tokens, status badges.                                                                                     |
| 20  | 2026-12-25 | Setup             | "give me project setup guide", "anlysis so far conversation create prompt log"                                   | Setup guide, this analysis.                                                                                                       |

## 2. What worked

- **Phased delivery.** Asking for one phase at a time, with review gates, kept each piece testable. Phases 3 to 9 each had a clear checklist.
- **Design before code.** The Phase 2 architecture caught several issues before implementation, such as tenant scoping and the need for generated-column unique indexes.
- **Log-driven debugging.** Most runtime problems were resolved by reading `storage/logs/laravel.log` and matching the exact error to a cause. Examples: the `Could not resolve host` placeholder, the `Connection refused` stub, and the `GET` 405 on a POST-only route.
- **Database-level guarantees.** Idempotency, one active subscription per customer, and one open plan period are enforced by unique indexes, not only application code. The Tinker checks confirmed this directly.
- **Explicit trade-offs.** Each phase listed known limits, such as pooled usage, the 3-day aggregation lookback, and the crash-between-success-and-commit gap.

## 3. What didn't work well

- **Platform assumptions.** Windows PowerShell commands were given before the user's Ubuntu environment was known. This caused repeated conversion work for scripts, the export tool, and the README.
- **Copies drifting from the design.** Several files in the project did not match the phase instructions, such as the Phase 6 command, the Phase 8 event dispatch, and the Phase 7 test. Each needed a full-file replacement later. Giving complete files at the start would have prevented this.
- **Untested code.** Much of the code was delivered without being run. Test failures in Phases 8 and 9 (fixture duplicates, an ambiguous column, a wrong merchant scope in a test) show that setup code needs the same review as production code.
- **Scope growth.** The customer features and image-edit feature were added quickly, then removed for the URL validation pivot. The image-edit work was partly wasted effort.
- **Shell paste artifacts.** Pasted commands sometimes included terminal escape codes (`[200~`) or broke heredocs. Shorter one-line commands would have avoided that.

## 4. Security and process notes

- **Secrets in chat.** A merchant API key was pasted into the conversation, and a plaintext password was requested. The key should be rotated and never committed. Use environment variables for real keys.
- **Passwords.** Passwords are hashed and cannot be read back. The correct approach is to reset them, as was done.
- **Session isolation.** Merchant and customer sessions shared `localStorage`, which caused one role to overwrite the other. The fix was role-scoped `sessionStorage`.
- **Validator behavior.** A validator response with `valid: false` is currently charged as a successful call. This is a product decision that should be confirmed.

## 5. Status for submission

| Area                        | Status                                                             |
| --------------------------- | ------------------------------------------------------------------ |
| Phase 3 schema and guards   | Verified (idempotency and immutability checks passed)              |
| Phases 4 to 8 test suites   | Partially verified (some fixes applied, full summary still needed) |
| Phase 9 race and scale runs | Not yet run on Ubuntu                                              |
| Phase 10 README metrics     | Placeholders remain                                                |
| URL validation unit tests   | Written, not yet confirmed passing                                 |
| Frontend                    | Builds not confirmed                                               |

Mark a requirement Verified only after its tests pass on your machine.
