# Implementation Progress

Last updated: 15 December 2026

## Backend Foundation

| Milestone | Task | Status | Files changed | Tests | Commit | Blocker | Next action |
|---|---|---|---|---|---|---|---|
| 0 | Repository and runtime audit | SELESAI | `docs/backend/IMPLEMENTATION-PROGRESS.md`, `docs/backend/MILESTONE-0-AUDIT.md` | See audit | — | PHP runtime is 8.5, project targets 8.4; project DB is not configured | Resolve runtime/database before Milestone 1 |
| 1 | Laravel environment and database foundation | BELUM DIMULAI | — | — | — | Dependent on runtime/database decision | Create migrations after MySQL database wiring |
| 2 | Admin authentication and authorization | BELUM DIMULAI | — | — | — | Dependent on migration foundation | Implement after Milestone 1 quality gate |
| 3 | Shared backend infrastructure | BELUM DIMULAI | — | — | — | — | Implement minimum shared patterns when domains need them |
| 4 | Foundation quality gate | BELUM DIMULAI | — | — | — | Existing PHP feature-test failure | Run after Milestones 1–3 |

## Backend E-Commerce

All milestones 5–16: **BELUM DIMULAI**. Blocked by required preceding Foundation milestones.

## Frontend Storefront

All milestones 17–21: **BELUM DIMULAI**. Existing Blade storefront remains intact pending database-backed catalog.

## Testing and Quality

- JavaScript frontend tests: 40 passed.
- Vite production build: passed.
- Composer validation: passed.
- Pint check: failed on pre-existing formatting in four files.
- PHPUnit: 1 failure in `HomeTest::test_category_directory_is_a_separate_page`; expected literal text assertion conflicts with escaped HTML output.

## External Integrations

| ID | Status | Required information |
|---|---|---|
| BLOCKER-PAYMENT-01 | TERHAMBAT | DOIT.id merchant credentials and current API/webhook documentation |
| BLOCKER-SHIPPING-01 | TERHAMBAT | Shipping provider, credentials, origin, enabled couriers/services |
| BLOCKER-INVENTORY-01 | TERHAMBAT | Stock reservation and release policy |
| BLOCKER-ORDER-01 | TERHAMBAT | Final order/payment expiry, cancellation, refund/return policy |
| BLOCKER-BRANCH-01 | TERHAMBAT | Verified branch address, contact, hours, Maps URL, coordinates |
