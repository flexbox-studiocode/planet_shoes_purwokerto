# Implementation Status

Last updated: 15 December 2026 · Commit `6d16e93`

| Area | Status | Notes |
|---|---|---|
| Laravel 13 + PHP 8.4 + MySQL 8.4 foundation | SELESAI | 6 migrations, InnoDB, utf8mb4_unicode_ci |
| Models, enums, services | SELESAI | 22 models, 4 enums, money as integer cents |
| Admin auth (session) + authorization | SELESAI | `admin`/`staff` roles, admin-only write access, login rate limit |
| Master data CRUD | SELESAI | Branches (Purwokerto, Purbalingga), categories, brands |
| Products / variants / images | SELESAI | Archive via `status`, no hard delete |
| Global inventory + movement audit | SELESAI | `lockForUpdate()`, mutation audit rows |
| Guest cart | SELESAI | Session token, 30-day expiry |
| Guest checkout | SELESAI | Server-recalculated totals, duplicate submit protection |
| Shipping adapter | SEBAGIAN | Interface + local/test mock; real provider blocked |
| DOIT.id payment | TERHAMBAT | Skeleton throws, disabled by default |
| Manual transfer + proof + approval | SELESAI | Private disk, admin approve/reject |
| Order management | SELESAI | Separate order/payment status, transitions, history, tracking |
| Promotions, banners, reviews, reports, dashboard | SELESAI | CSV export with UTF-8 BOM |
| Storefront DB integration | SELESAI | Home, catalog, product, cart, checkout, order status |
| Tests | LULUS | PHPUnit 22/141 (MySQL), JS 40, Pint, Vite build |

## Blockers

- **BLOCKER-PAYMENT-01** — DOIT.id merchant credentials + current API/webhook docs missing.
- **BLOCKER-SHIPPING-01** — shipping provider, couriers, origin, credentials not confirmed.
- **BLOCKER-INVENTORY-01** — stock reservation policy not approved (deduction only on verified payment).
- **BLOCKER-ORDER-01** — order/payment expiry, cancellation, refund policy not approved.
- **BLOCKER-BRANCH-01** — verified branch NAP data (address, phone, hours, Maps, coordinates) not provided.

## Recommended next steps

1. Collect the five blocker inputs above from the client.
2. Implement the real shipping provider and DOIT.id adapter behind the existing interfaces.
3. Approve and implement an inventory reservation policy if oversell risk matters.
4. Fill verified branch NAP data and re-run `BranchSeeder`.
5. Run `php vendor/bin/phpunit`, `npm test`, `npm run build` before every release.
