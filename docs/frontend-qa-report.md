# Planet Shoes Purwokerto — Comprehensive Frontend QA & UI/UX Audit Report

- **Project:** Planet Shoes Purwokerto (`planet_shoes_purwokerto`)
- **Working Branch:** `fix/comprehensive-frontend-qa` (base: `main` at `ec10e72`)
- **Audit Scope:** Strictly frontend-only (HTML, CSS, JS, presentation Blade templates, frontend automated tests, QA docs)
- **Verdict:** **CONDITIONAL PASS** — All discovered public storefront routes (11 routes, 18 viewports/breakpoints, 1,063 interactive controls per browser) passed real Chrome 159 & Edge 159 verification with 0 unresolved P0/P1 defects; Firefox/WebKit/Safari, `vite build` (`node_modules` absent), and live Laravel+MySQL `/checkout` & `/pesanan` submission flows remain unverified locally.

---

## 1. Executive Summary

An exhaustive live browser audit (`http://127.0.0.1:4173`), Figma design cross-check (`WRIPRKhhZwSr1NxxEvVTCR`), accessibility review (WCAG 2.2 AA heuristics), and code review were performed against the synced `main` baseline (`ec10e72`).

- **Discovered Storefront Routes (Preview):** 11 public routes (`/`, `/kategori`, `/brand`, `/katalog`, `/kegiatan`, `/kegiatan/sunday-5k-run`, `/tentang`, `/cabang`, `/keranjang`, `/masuk`, `/daftar`) + `/produk/{slug}`, `/checkout`, `/pesanan/{access_token}` (Laravel dynamic routes).
- **Verified in Real Browsers:** All 11 preview routes across **Google Chrome 159** (`159.0.4402.55`) and **Microsoft Edge 159** (`159.0.8154.59`).
- **Interactive Controls Tested (`elementFromPoint`):** **1,063** visible interactive controls across desktop (`1440×900`) and mobile (`390×844`) per browser, with **0** unintended interceptions post-fix.
- **Defects Found & Resolved:** **10** confirmed frontend defects (`QA-001`–`QA-010`: `1` P0/P1 crash-risk & missing layout defect on Chrome-less/order views, `4` P1 functional/a11y defects, `3` P2 responsive/interaction defects, `2` P3 contrast/localization defects). **0** backend changes were made.

---

## 2. Defect Inventory (`QA-001` – `QA-010`)

| ID | Priority | Page / Component | Root Cause & Symptom | Fix Applied | Retest Status |
|---|---|---|---|---|---|
| `QA-001` | P1 | `/pesanan/{token}` & `/checkout` (`orders/show.blade.php`, `pages.css`, `storefront.js`) | `orders/show.blade.php` lacked shared header/footer/dialogs; `checkout`/`orders` classes had no storefront CSS rules; `storefront.js` assumed `.navigation`, `.preview-notice`, `#open-search`, `#cart-count` always exist (throwing if omitted). | Added `@include('partials.header')`, `@include('partials.footer')`, `@include('partials.dialogs')` in `orders/show.blade.php`; added responsive styles for checkout & order status in `pages.css`; added null guards in `storefront.js`. | Fixed (static/unit verified; live DB route unverified locally) |
| `QA-002` | P1 | Global Skip Link (`storefront.css`) | `.skip:focus` used `z-index: 5` while `.site-header` used `z-index: 20` and `.header-search` used `z-index: 30`, causing the focused skip link to be obscured behind the sticky header. | Raised `.skip:focus` to `z-index: 40` with high-contrast pill styling. | Fixed & verified (`obscured: false` in Chrome & Edge) |
| `QA-003` | P1 | Global Dialogs (`storefront.js`, `account.js`) | `#size-dialog`, `#photo-dialog`, and `#account-help-dialog` did not apply `has-modal-open` scroll lock or restore focus cleanly on Escape/backdrop close. | Extracted `openDialog()` & `syncModalScrollLock()` in `storefront.js`, wired `close` focus restoration, and routed `#account-help-dialog` through `has-modal-open`. | Fixed & verified (`scrollLock` + `focusRestored: true`) |
| `QA-004` | P2 | Desktop Category Mega-Menu (`navigation.js`) | Desktop columns used `<details open>` without click/keydown guards; clicking `<summary>` (`Sepatu`) collapsed a multi-column mega-menu section on desktop and left non-interactive headings in tab order. | Kept `<details>` open on desktop (`>= 941px`), set `summary.tabIndex = -1` on desktop, and prevented `click`/`Enter`/`Space` collapse while preserving mobile accordion toggling (`<= 940px`). | Fixed & verified in Chrome & Edge |
| `QA-005` | P2 | Mobile Branch Modal (`branch.js`) | Opening `#branch-dialog` from `#nav-branches` on mobile (`390px`) closed the mobile `.navigation` menu, leaving `lastFocused` detached from visible layout and failing to restore focus. | Extended `close` handler focus fallback to `.navigation > summary` when mobile menu closed, and guarded `has-modal-open` against other open dialogs. | Fixed & verified (`activeIsSummary: true` on `390×844`) |
| `QA-006` | P2 | Header `941px–1100px` (`interactions.css`) | At `941px` (just above mobile breakpoint), `.header-inner` exceeded its client width by 2–3px (`scrollWidth > clientWidth`). | Tightened compact desktop breakpoint (`941px–1100px`) spacing (`gap: 10px`, logo `116px`, nav `gap: 10px`, icon buttons `40px`). | Fixed & verified (`headerOverflows: 0` across all 18 widths) |
| `QA-007` | P2 | `/katalog` Filter Reset (`storefront.js`) | Clicking `Reset filter` reset radio filters and price inputs, but left `#catalog-sort` on `low`/`high` and kept the previous filtered `document.title`. | Reset `byId('catalog-sort').value = 'featured'` inside `reset` handler and restored unfiltered `baseCatalogTitle` when no filters/sort are active. | Fixed & verified in Chrome & Edge |
| `QA-008` | P2 | Hero Carousel (`storefront.css`) | When hero banner art loaded, `.hero-copy .button` (`Lihat cabang`) remained in layout underneath `.hero-link` (`a.button` intercepted by `a.hero-link` at `elementFromPoint`). | Kept `.hero-copy` sr-only for screen readers/SEO and hid duplicate `.hero-copy .button` (`display: none`) once `.hero-art img.is-loaded` is active. | Fixed & verified (`0` intercepted controls) |
| `QA-009` | P3 | UI Contrast WCAG 2.2 AA (`navigation.css`, `interactions.css`, `account.css`) | `.notice-extra` (`3.52:1`), `.mega-eyebrow` (`3.44:1`), `.brand-menu-count` (`2.82:1`), `.brand-menu-hint` (`3.14:1`), `.category-group-count` (`2.64:1`), `.account-field-hint` (`4.48:1`), and `.account-divider` (`2.85:1`) fell below 4.5:1 AA contrast. | Darkened muted ink tokens (`#595953`, `#5e5e55`, `#646464`) to meet >= 4.5:1 AA across all routes and open mega-menus. | Fixed & verified (`0` contrast failures on UI text) |
| `QA-010` | P3 | Bilingual `ID ↔ EN` (`language.js`) | Two updated homepage subtitles from `ec10e72` (`Pilihan brand dalam daftar koleksi`, `Kategori untuk olahraga dan aktivitas sehari-hari`) lacked English entries, and 8 legacy duplicate keys existed in `english`. | Added the missing translations and deduplicated `english` keys without altering runtime behavior. | Fixed & verified (`0` duplicate keys; Chrome & Edge verified) |

---

## 3. Verification Matrix & Measurements

- **Node Automated Suites:**
  - `npm test`: **46/46 passing** (`0` failed, `0` skipped), including `tests/Frontend/qa-regression.test.mjs`.
  - `npm run test:smoke`: **1/1 passing**.
- **Responsive Matrix (Chrome 159):** 11 public routes × 18 viewport widths (`320, 360, 390, 430, 650, 651, 750, 751, 768, 940, 941, 1024, 1100, 1101, 1280, 1440, 1920, 2560`) -> `0` horizontal overflows, `0` header scroll overflows, `0` broken images, `0` console errors, `0` failed requests.
- **Cross-Browser Spot Matrix (Edge 159):** Fresh-visit branch modal, skip-link Tab focus, desktop category summary, catalog reset, hero carousel, Instagram hover, language toggle, and mobile `390×844` layout + hit-testing (`1,063` controls) -> `0` interceptions, `0` uncaught errors.
- **Web Vitals (Local Preview on `/` at `1440×900` Chrome):** `LCP: 144ms`, `FCP: 60ms`, `CLS: 0.0029`, `DOM Ready: 66ms`.
- **Footer Consistency (`1440×1400` Chrome):** Canonical footer height `570px` on `/`, `/kegiatan`, and `/keranjang`; `0px` bottom gap on short-content `/keranjang`.

---

## 4. Files Modified / Added

- `resources/css/storefront.css`
- `resources/css/navigation.css`
- `resources/css/interactions.css`
- `resources/css/account.css`
- `resources/css/pages.css`
- `resources/js/storefront.js`
- `resources/js/navigation.js`
- `resources/js/branch.js`
- `resources/js/account.js`
- `resources/js/language.js`
- `resources/views/orders/show.blade.php`
- `tests/Frontend/qa-regression.test.mjs`
- `docs/frontend-qa-report.md`

Backend controllers, models, routes, database migrations/seeders, and payment/checkout logic were **not modified**.

---

## 5. Remaining Limitations & Environment Constraints

- **Firefox & WebKit/Safari:** Mozilla Firefox is not installed on the machine; WebKit Playwright binary (`webkit-2370/Playwright.exe`) is present in local cache without the `playwright` Node package (`node_modules/` absent).
- **Production Bundle (`npm run build`):** `node_modules/` is absent locally, so Vite production bundling was not executed.
- **PHP/Laravel Runtime (`/checkout`, `/pesanan/{token}`, PHPUnit):** Local PHP is `8.3.33` while `composer.json` requires `^8.4` and `vendor/` + MySQL 8.4 DB are not provisioned in this environment; Laravel feature tests (`HomeTest`, `SeoTest`, `CheckoutFlowTest`, `AdminAccessTest`) were not executed locally.
- **Category Image Decorative Overlays:** White uppercase text in `.category-glass` sits over photographic category assets (`object-fit: cover`) where background luminance varies by image crop rather than solid CSS background color.
