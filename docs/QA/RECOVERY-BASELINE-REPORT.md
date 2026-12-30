# Recovery Baseline Report — Planet Shoes Purwokerto

**Date:** 2026-12-30
**Repo:** flexbox-studiocode/planet_shoes_purwokerto
**Reporter:** Automated recovery agent (Milestone 0)
**Status:** BASELINE CAPTURED — pre-fix state

---

## 1. Git State

| Item | Value |
|---|---|
| Current branch | `main` |
| Working tree | clean (no uncommitted changes) |
| HEAD | `49d159151261105c83c6d9829ed0aeb112dc135a` |
| Sync vs `origin/main` | 0 ahead / 0 behind |
| `feature/brand-address-map-instant-delivery` | `dfc0f94` — fully merged into `main` via PR #111, then `main` advanced 2 commits past merge (`49d1591`, `90810e1`) |
| Local vs `origin/feature/...` | in sync (0/0) |
| Remote | `origin` → github.com/flexbox-studiocode/planet_shoes_purwokerto |

Local modifications: **none.** No stash, no untracked app code. Safe to plan fixes without losing work.

Notable local branches: `feature/brand-address-map-instant-delivery`, `feat/multi-branch-purwokerto-purbalingga`, several `feat/*` UI branches, `fix/*` branches — all either merged or in review.

## 2. Environment

| Item | Value |
|---|---|
| PHP | 8.4.28 (CLI matches target) |
| Laravel | 13.48.0 (composer.lock) |
| DB | MySQL 8.4.13 (lerd), database `planet_shoes_purwokerto` |
| Treated as | data-bearing DB — no wipe, no `migrate:fresh`, no truncate |
| Other schemas on server | `karyalab`, `karyalab_testing` (unrelated projects — do not touch) |

## 3. Migration Status

39 migrations recorded in `migrations` table — all batch 1.
**1 migration PENDING:** `2026_12_30_000003_add_product_trash_and_photo_colors` (adds `softDeletes()` to `products` + `color` to `product_images`).

This is the root cause of Bug #1 (homepage 500): the code was deployed at commit `dfc0f94+` but the migration never ran locally.

## 4. Actual Schema vs Code Expectations (key tables)

### `products` (15 cols)
Has: `id, branch_id, category_id, brand_id, name, slug, description, status, is_featured, meta_title, meta_description, sort_order, sort_slot, created_at, updated_at`
**MISSING: `deleted_at`** — but `Product` model uses `SoftDeletes` → every storefront query that applies the soft-delete `WHERE NOT EXISTS (... products.deleted_at ...)` fails with `SQLSTATE[42S22] Column not found: 1054`.

Unique: `products_branch_slug_unique(branch_id, slug)`, `products_sort_slot_unique(sort_slot)`.

### `reviews` (11 cols)
Has `deleted_at` (added 2026_12_19_000001). `Review` model uses `SoftDeletes`. **Consistent.**

### `users` (10 cols)
Has: `id, name, email, password, role, branch_id, is_active, remember_token, created_at, updated_at`.
**There is NO `branch` column — by design.** Architecture is `users.branch_id` (FK → branches). `User` model, `BranchScope`, `ResolveAdminBranch` all use `branch_id`.

Root cause of Bug #2 (admin login 500): `Admin\AuthController::login()` passes the validated request **including the `branch` form field** into `Auth::attempt($credentials + ['is_active' => true])`. Eloquent's attempt() turns every credential key into a `WHERE` column, producing `... where branch is null` on a column that does not exist. The `branch` POST field is a **UI selector** (branch slug), not a database credential.

### `product_images`
**MISSING: `color`** — same pending migration; needed by variant-photo sync feature (`90810e1`).

## 5. Branch Model / Multi-Branch Context

- `branches` table present with coordinates (`2026_12_22_000001_add_branch_coordinates` ran).
- `BranchContext` / `BranchScope` services exist; admin session key `BranchScope::ADMIN_SESSION_KEY` stores selected branch slug.
- Super Admin rule: `role = ROLE_ADMIN && branch_id = null` → all branches (User::isSuperAdmin).
- Branch admins pinned via `belongsToBranch()` + `canManageBranchScoped()`.

## 6. Error Inventory (pre-fix)

| # | Severity | Error | Location | Root cause |
|---|---|---|---|---|
| 1 | Critical | Homepage 500 `Unknown column 'products.deleted_at' in 'EXISTS subquery'` | `HomeController.php:36` (catalogQuery → `Product::public()`) | Pending migration never applied to DB |
| 2 | Critical | Admin login 500 `Unknown column 'branch' in 'where clause'` on `select * from users where email=? and branch is null and is_active=1` | `Admin\AuthController.php:45` | `branch` form field leaked into `Auth::attempt()` credentials |

Consequences: every storefront page using `catalogQuery()` (home, catalog, brand, product detail, search) is down; every admin login with a branch selector submitted is down.

## 7. Fix Plan (safe, additive)

1. **Bug #1:** run `php artisan migrate` — applies the single pending additive migration (adds nullable `deleted_at` + nullable `color`; no destructive change). Idempotent by migration tracking. No data loss: `ALTER TABLE ADD COLUMN` nullable.
2. **Bug #2:** change `Auth::attempt($credentials + ['is_active' => true], $remember)` to attempt with **only** `email` + `password` + `is_active`, keeping the `branch` field for post-login branch matching only (already implemented below line 59). No schema change needed.
3. Add regression tests for both.

## 8. Integrity Constraints Respected

- No `migrate:fresh`, no `db:wipe`, no truncation, no force push.
- `.env` never printed; credentials masked.
- Production (`planetshoes.id`, VPS) untouched — all work local.
