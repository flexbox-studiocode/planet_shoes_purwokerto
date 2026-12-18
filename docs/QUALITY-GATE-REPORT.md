# Quality Gate Report — Planet Shoes Purwokerto

**Run date:** 2026-12-18  
**Base commit:** `5e696b6` (local `main` = `origin/main`)  
**PHP:** 8.4.28 | **Laravel:** 13.48 | **Node test:** 56 pass

---

## 1. Masalah yang Ditemukan

| Area | Issue |
|------|-------|
| **Laravel Pint** | 8 files had local formatting regressions (`ordered_imports`, `unary_operator_spaces`, `not_operator_with_successor_space`, `blank_line_before_statement`, `method_argument_space`). |
| **Frontend test** | `tests/Frontend/performance.test.mjs` failed on `Laravel web routes contain no closures` because the assertion treated route-group closures in `routes/web.php` as forbidden route handlers. |
| **Security advisories** | `composer audit` reported 28 advisories from 7 packages: `guzzlehttp/guzzle`, `symfony/error-handler`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer`, `symfony/mime`, `symfony/routing`. |
| **Admin guard separation** | `EnsureAdmin` used the default guard. A customer session could be resolved by the admin middleware and trigger `Call to undefined method App\Models\Customer::canManage()`. |
| **Customer profile** | Profile view used non-existent `$order->status`; order status label rendered blank. |
| **Admin customer data** | The admin “Pelanggan” page queried `Order` (guest recipients) instead of the `Customer` account table. |

---

## 2. Root Cause

| Area | Root Cause |
|------|------------|
| Pint regressions | Local edits introduced import ordering and spacing issues; no business logic was changed. |
| Frontend test failure | Assertion was too broad: it rejected every `function (` in `routes/web.php`, including Laravel route-group callbacks, rather than only inline route handler closures. |
| Security advisories | `composer.lock` pinned guzzle 8.7.0 and Symfony 8.2.1, below the patched releases (guzzle 8.8.1, Symfony 8.2.2). |
| Admin guard leak | `$request->user()` resolved the default `web` guard without checking the resolved model type. |
| Profile status | View referenced an attribute that does not exist on `Order`; the model uses `order_status`. |
| Customer admin page | Controller and views were written before the `customers` table existed and still treated orders as customers. |

---

## 3. Perbaikan yang Dilakukan

### 3.1 Laravel Pint
Ran `php vendor/bin/pint` to auto-fix all 8 files. Final state: no formatting diff remaining from the original commit.

### 3.2 Frontend route-closure assertion
Scoped the assertion to inline route handlers:

```js
assert.doesNotMatch(webPhp, /Route::(?:get|post|put|patch|delete|match|any)\([^;]*,\s*(?:fn|function)\s*\(/s);
```

Route-group closures remain allowed; the test still rejects controller closures.

### 3.3 Security and dependency updates
Ran `composer update --with-all-dependencies`. Updated packages:

| Package | Before | After |
|---------|--------|-------|
| `guzzlehttp/guzzle` | 8.7.0 | **8.8.1** |
| `guzzlehttp/psr7` | 3.6.1 | **3.7.0** |
| `laravel/framework` | v13.46.0 | **v13.48.0** |
| `symfony/console` | v8.2.1 | **v8.2.2** |
| `symfony/error-handler` | v8.2.1 | **v8.2.2** |
| `symfony/http-foundation` | v8.2.1 | **v8.2.2** |
| `symfony/http-kernel` | v8.2.1 | **v8.2.2** |
| `symfony/mailer` | v8.2.1 | **v8.2.2** |
| `symfony/mime` | v8.2.1 | **v8.2.2** |
| `symfony/routing` | v8.2.1 | **v8.2.2** |
| `laravel/pint` | v1.32.3 | **v1.33.0** |

`composer audit`: **No security vulnerability advisories found.**

### 3.4 Admin guard separation
- `EnsureAdmin` now resolves `$request->user('web')`.
- Added `instanceof App\Models\User` check so a customer session cannot reach admin middleware.
- Admin customer route binding changed from `{order}` to `{customer}`.

### 3.5 Admin customer data
- `OperationsController::customers()` now queries `Customer` with `orders_count` and `orders_sum_grand_total`.
- Search covers name, email, and phone.
- Customer detail page shows account profile and related orders.
- Both admin customer views now use the `Customer` model.

### 3.6 Customer profile status
- `resources/views/customer/profile.blade.php` now renders `$order->order_status->label()`.

### 3.7 Customer authentication tests
Added `tests/Feature/CustomerAuthenticationTest.php` with 5 tests:
1. Registration, login, profile view/update, password change, logout.
2. Password-reset token expiry and reuse rejection.
3. Inactive customer login rejection.
4. Admin credentials cannot log in through the customer guard.
5. Customer profile displays name and related orders.

---

## 4. Dependency Updates

See section 3.3. All updates remain compatible with **Laravel 13** and **PHP 8.4**. No `--ignore-platform-reqs` was used.

---

## 5. Final Test Results

| Command | Result |
|---------|--------|
| `php vendor/bin/pint --test` | ✅ Passed |
| `php vendor/bin/phpunit --testdox` | ✅ 32 tests, 227 assertions — OK |
| `npm test` | ✅ 56 tests, 0 failures |
| `npm run build` | ✅ Vite build successful |
| `composer audit` | ✅ No advisories found |

---

## 6. Customer Authentication Status

| Item | Status |
|------|--------|
| Registration | ✅ Tested |
| Login / logout | ✅ Tested |
| Profile view | ✅ Tested |
| Profile update | ✅ Tested |
| Password update | ✅ Tested |
| Forgot / reset password | ✅ Reset token lifecycle tested |
| Expired token | ✅ Tested |
| Token reuse | ✅ Rejected |
| Customer/admin guard separation | ✅ Tested |
| Customer-order relation | ✅ Profile renders related order |

---

## 7. Admin Console Status

| Item | Status |
|------|--------|
| Resource CRUD | ✅ Categories, brands, products, banners, promotions, branches, inventory, orders, payments, reviews, reports |
| Role and permission | ✅ `canManage` middleware tests cover admin, product, order, service, staff |
| Safe delete | ✅ Products archived via `status = inactive`; category/brand/branch deletes remain subject to database FK rules |
| Parent/submenu | ✅ Sidebar groups render only abilities the current role owns |
| Password visibility | ✅ Shared `resources/js/password-toggle.js` remains wired |
| Customer data | ✅ Admin page now reads `customers` table with order summary |
| Dashboard | ✅ Role-scoped today orders, pending payments, revenue, low stock |
| Cross-role access | ✅ Covered by `AdminAccessTest` and `AdminSystemTest` |

---

## 8. Git Status

- `git fetch origin` completed.
- Local `main` and `origin/main` both at `5e696b6` before staged commits.
- No `git reset --hard`, no `git clean`, no force push.
- Recovery snapshot preserved at `/tmp/opencode/planet_shoes_recovery_20261218_232758/`.
- `storage/framework/testing/` remains untracked test cache and is not committed.

---

## 9. Changes Ready to Commit

| File | Change |
|------|--------|
| `app/Http/Middleware/EnsureAdmin.php` | Resolve `web` guard and require `User` instance |
| `app/Http/Controllers/Admin/OperationsController.php` | Admin customer listing/detail uses `Customer` |
| `routes/admin.php` | Bind `{customer}` instead of `{order}` |
| `resources/views/admin/operations/customers.blade.php` | Customer account table |
| `resources/views/admin/operations/customer.blade.php` | Customer profile and order history |
| `resources/views/customer/profile.blade.php` | Render actual order status label |
| `tests/Frontend/performance.test.mjs` | Scope closure assertion to inline route handlers |
| `tests/Feature/CustomerAuthenticationTest.php` | Customer auth feature tests |
| `composer.lock` | Patched dependency versions |
| `docs/QUALITY-GATE-REPORT.md` | This report |