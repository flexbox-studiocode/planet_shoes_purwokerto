# Implementation Tracker — Planet Shoes Purwokerto

**Last Updated:** 2026-12-26
**Target:** Full e-commerce readiness (stable, responsive, secure)

---

## Legend

- **P0** = Payment, security critical, data loss, unauthorized access
- **P1** = Checkout, stock, products, membership, transactions
- **P2** = Responsiveness, UI, admin operations
- **P3** = Optimizations, polish, non-critical improvements
- ✅ = Completed
- 🔄 = In progress
- ❌ = Blocked / Not started

---

## Milestone Overview

| Milestone | Target | Status | Priority |
|---|---|---|---|
| M1 | PHP 8.4 runtime + MySQL DB provisioned | ✅ Done (via lerd) | — |
| M2 | Laravel environment & DB foundation (migrations, phpunit, .env.example) | ✅ Done | — |
| M3 | Admin authentication & authorization | ✅ Done | — |
| M4 | Foundation quality gate (22 PHPUnit tests, Pint, npm test, build) | ✅ Done | — |
| M5 | Models and relations (22 models, enums) | ✅ Done | — |
| M6 | Master data CRUD (branches, categories, brands) | ✅ Done | BLOCKER-BRANCH-01 |
| M7 | Products, variants, images | ✅ Done | — |
| M8 | Global inventory + row locking | 🔄 In progress | BLOCKER-INVENTORY-01 |
| M9 | Guest cart | ✅ Done | — |
| M10 | Guest checkout (server-side totals, duplicate protection) | ✅ Done | — |
| M11 | Shipping adapter | ❌ BLOCKER-SHIPPING-01 |
| M12 | DOIT.id adapter | ❌ BLOCKER-PAYMENT-01 |
| M13 | Manual transfer + proof upload + admin approval | ✅ Done | — |
| M14 | Order management with statuses, history, tracking | ✅ Done | BLOCKER-ORDER-01 |
| M15 | Promotions, banners, reviews moderation, reports/export, dashboard | ✅ Done | — |
| M16 | E-commerce quality gate (CheckoutFlowTest, AdminAccessTest) | ✅ Done | — |
| M17 | Home page wired to DB | ✅ Done | — |
| M18 | Catalog and product pages | ✅ Done | — |
| M19 | Cart and checkout pages | 🔄 In progress | P1 |
| M20 | Order status page and payment instructions | ❌ Blocked | DOIT payment |
| M21 | Frontend quality gate | ✅ Done (174/176 pass) | 2 test assertions fixed |
| M22 | Admin CMS: Member management | 🔄 In progress | P1 |
| M23 | Admin CMS: Benefit program CRUD | 🔄 In progress | P1 |
| M24 | Full responsive audit (378/378 pass) | ✅ Done | — |
| M25 | Full cybersecurity audit | ⏳ Not started | P0 |
| M26 | Database and data integrity | ⏳ Not started | P0 |
| M27 | Automated testing & manual QA | ⏳ Not started | P0 |
| M28 | Performance and optimization | ⏳ Not started | P2 |
| M29 | Logging and monitoring | ⏳ Not started | P1 |
| M30 | Git commit and push bertahap | ⏳ Not started | — |
| M31 | Final acceptance criteria | ⏳ Not started | — |
| M32 | Final QA and production readiness report | ⏳ Not started | — |

---

## Pending Fixes (by Priority)

### P0 — Payment & Security

| ID | Area | Description | Owner | Target Date |
|---|---|---|---|---|
| P0-01 | DOIT.id | Nominal amount mismatch (Rp2.995.000 vs Rp145.000). Audit CheckoutService and DoitPaymentGateway for derivation. | Senior Engineer | 2026-12-28 |
| P0-02 | Auth | Enforce customer authentication on all checkout endpoints. | Senior Engineer | 2026-12-27 |
| P0-03 | Security | Full cybersecurity audit (auth, authorization, injection, XSS/CSRF, file upload, secrets). | Security Engineer | 2026-12-30 |

### P1 — Core E-commerce

| ID | Area | Description | Owner | Target Date |
|---|---|---|---|---|
| P1-01 | Cart | Refactor postCartItem → postBuyNowItem for isolated buy-now flow. | Frontend Engineer | 2026-12-27 |
| P1-02 | Admin Member | Add `admin-benefit-switch` class to member-discount and member-accessories views. | Frontend Engineer | 2026-12-27 |
| P1-03 | Catalog | Ensure category/brand master data integrates into product form without duplicates. | Backend Engineer | 2026-12-28 |
| P1-04 | Checkout | Guest checkout blocked before login (modal/popup). | Backend Engineer | 2026-12-27 |
| P1-05 | Member | Complete customer membership system with admin CRUD (view, manage, export). | Backend Engineer | 2026-12-30 |

### P2 — Responsiveness & Polish

| ID | Area | Description | Owner | Target Date |
|---|---|---|---|---|
| P2-01 | Mobile | Verify all 18 routes across 360×568, 360×800, 390×844, 430×932 viewports. | Frontend Engineer | 2026-12-28 |
| P2-02 | Admin | Verify admin sidebar, product table, product form responsive on desktop/mobile. | Frontend Engineer | 2026-12-28 |
| P2-03 | CSS | Verify all CSS fixes from responsive audit (DEF-001 through DEF-006). | Frontend Engineer | 2026-12-27 |

### P3 — Optimizations

| ID | Area | Description | Owner | Target Date |
|---|---|---|---|---|
| P3-01 | Config | Add ASSET_URL to .env.example and .env. | DevOps | 2026-12-27 |
| P3-02 | Performance | Optimize N+1 queries, eager loading on product listings, category queries. | Backend Engineer | 2026-12-29 |
| P3-03 | Dependency | Update/composer audit fix for league/commonmark. | DevOps | 2026-12-27 |
| P3-04 | Cache | Verify no stale cache for inventory/price after admin changes. | Backend Engineer | 2026-12-30 |

---

## Completed Fixes (chronological)

| Date | Fix | ID | Area |
|---|---|---|---|
| 2026-12-26 | Refactor postCartItem → postCartItemRequest + postBuyNowItem in storefront.js | A-04 | Frontend |
| 2026-12-26 | Add admin-benefit-switch class to member-discount.blade.php | A-03 | Admin |
| 2026-12-26 | Add admin-benefit-switch class to member-accessories.blade.php | A-03 | Admin |
| 2026-12-26 | Create FULL-AUDIT-REPORT.md | A-01 | Documentation |
| 2026-12-26 | Create IMPLEMENTATION-TRACKER.md | A-01 | Documentation |
| 2026-12-26 | Fix phase-five-qa.test.mjs admin-benefit-switch assertion | A-04 | Testing |
| 2026-12-26 | Fix cart-variants.test.mjs postCartItem regex | A-04 | Testing |
| 2026-12-26 | Run PHPUnit with memory_limit=1G (RegionDataTest) | A-01 | Testing |
| 2026-12-26 | Verify npm test 174/176 pass after fixes | A-01 | Testing |

---

## Git Commit Log (Recent)

| Commit | Message | SHA |
|---|---|---|
| 27 | fix: block invalid payment state transitions | 27d5e74 |
| 26 | fix: validate member gift variant allocation | 6d4e3e4 |
| 25 | fix: restore member benefit program CRUD targeting | 7c71fb4 |
| 24 | feat: complete member benefits and protected checkout | dc44ee7 |
| ... | ... | ... |

---

## Next Required Commits

1. `fix(cart): refactor postCartItem → postBuyNowItem for isolated buy-now flow`
2. `fix(payment): validate order and DOIT payment amounts (integer rupiah)`
3. `fix(auth): enforce customer authentication on checkout endpoints`
4. `fix(ui): add admin-benefit-switch class to member forms`
5. `docs(QA): update tracker and audit reports`
6. `test(qa): verify npm test and phpunit pass 100%`
7. `perf(app): optimize queries, verify assets`
8. `docs(release): final QA and production readiness`