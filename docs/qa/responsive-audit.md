# Comprehensive Responsive QA Audit — Planet Shoes Purwokerto

> **Status**: Complete (`before` audit → root-cause fixes → multi-engine `after` regression audit)  
> **Branch**: `fix/comprehensive-responsive-qa` (branched from `origin/main` `3797bc0`)  
> **Target Preview URL**: `http://127.0.0.1:4173` (`scripts/preview.mjs`)  
> **Audit Date**: 2026-12-25

---

## 1. Environment & Coverage

### Browser Engines Tested
| Engine | Version | Scope | Post-Fix Result |
| :--- | :--- | :--- | :--- |
| Chromium (Google Chrome channel) | `159.0.8154.113` | 18 routes × 21 viewports (378 checks) + interactive states at 5 viewports + PR #76 hover check | **PASS** (378/378 checks, 0 issues, 0 interactive findings) |
| Firefox (Playwright) | `162.0.1` | 10 core routes × 8 key viewports (80 checks) | **PASS** (0 real layout/overflow/clip issues; 1 known inline-anchor `clientW=0` quirk on `.social-link`) |
| WebKit (Playwright / Safari engine) | `27.2` | 10 core routes × 8 key viewports (80 checks) + interactive states at 5 viewports | **PASS** (80/80 checks, 0 issues, 0 interactive findings) |

### Viewports Tested
- **Mobile**: `320×568`, `360×800`, `390×844`, `430×932`, `844×390` (landscape)
- **Tablet**: `768×1024` (portrait), `820×1180` (portrait), `1024×768` (landscape), `1180×820` (iPad Air landscape)
- **Breakpoint boundaries**: `650×800`, `651×800`, `760×900`, `761×900`, `940×900`, `941×900`, `1100×900`, `1101×900`, `1279×800`
- **Desktop**: `1280×800`, `1440×900`, `1920×1080`

### Routes Audited
- **Live static preview routes (18)**: `/`, `/?preview_auth=1`, `/katalog`, `/katalog?q=sepatu`, `/kategori`, `/brand`, `/kegiatan`, `/kegiatan/sunday-5k-run`, `/tentang`, `/cabang`, `/kontak`, `/pengaduan`, `/panduan-ukuran`, `/keranjang`, `/masuk`, `/daftar`, `/akun/lupa-kata-sandi`, `/kebijakan-privasi`.
- **Dynamic product card stress data** (mounted via live `/resources/js/components/product/ProductCard.js` on `/`, `/katalog`, `/brand`):
  1. Standard card (`QA Sepatu Running Test (Staging)`, `Rp 550.000` / `Rp 650.000`, `-15%`, missing image placeholder).
  2. Long name + high price + rating (`Ortuseight Catalyst Liberte V3 Special Edition FG Pro Performance Ultra`, `Rp 12.950.000` / `Rp 14.500.000`, `soldUnits: 1240`, `rating: 4.9`, 5 swatches, missing image).
  3. Short name (`Specs Lightspeed`, `Rp 349.000`).
  4. Sold-out card (`soldOut: true`, disabled buttons).
- **Database/session-backed routes not served by static `preview.mjs`**: `/checkout`, `/produk/{slug}`, `/akun`, `/pesanan/{token}`, `/asisten-ai` — honestly marked `NOT TESTED` in runtime matrix (shared CSS audited statically).

### Interactive States Tested (Chrome & WebKit)
- `#branch-dialog` open bounds, `#size-dialog` open bounds, `#header-search` drawer, `#header-account-menu` popover (`?preview_auth=1`), desktop dropdowns (`Kategori`, `Brand`, `Cabang`), mobile navigation drawer, and injected `.chatbot-widget` (using real `resources/css/ai-chatbot.css`).

---

## 2. Defect Inventory & Resolution Status

| ID | Severity | Page(s) | Viewport(s) | Engine(s) | Summary | Before | After | Evidence |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **DEF-001** | **P0** | `/` (incl. `/?preview_auth=1`), shared `.product-card` | `1101×900`, `1180×820` (iPad Air), `1279×800` | Chrome, Firefox, WebKit | Product card action buttons (`+ Tambah Keranjang` & `Beli Sekarang`) overflow/clip inside 4-col home cards (14 instances clipped `4–11px`; disabled `STOK HABIS` button visibly truncated). | FAIL | **PASS** | `before/home-1180x820-ipad-air.png` → `after/home-1180x820-ipad-air.png`, `before/home-1279x800-cards.png` → `after/home-1279x800-cards.png` |
| **DEF-002** | **P1** | `/`, `/?preview_auth=1` | `320×568`, `360×800` | Chrome | Disabled `.product-actions .button` inside `.sold-out` cards extended `3px` past `.product-body` right padding; active `+ Tambah Keranjang` text crowded button borders at `320px`. | FAIL | **PASS** | `before/home-320x568-mobile.png` → `after/home-320x568-mobile.png` |
| **DEF-003** | **P1** | All 18 routes | `1101×900` | Chrome | Horizontal overflow (`+6px` to `+7px`, `scrollWidth=1107..1108 > 1101`) caused by `div.header-actions` / `a#open-cart.icon-button` overflowing `.header-inner` right edge when entering `@media (min-width: 1101px)` with active branch pill visible. | FAIL | **PASS** | `before/header-1101x900-overflow.png` → `after/header-1101x900.png` |
| **DEF-004** | **P1** | 8 routes (`/`, `/?preview_auth=1`, `/katalog`, `/katalog?q=sepatu`, `/brand`, `/kegiatan`, `/kegiatan/sunday-5k-run`, `/tentang`) | `941×900` | Chrome | `a#open-cart.icon-button` clipped `3–4px` past `.header-inner` right boundary (`right: 929..930 > headerRight: 926`). | FAIL | **PASS** | `before/header-941x900-clip.png` → `after/header-941x900.png` |
| **DEF-005** | **P1** | `/kategori` | `651×800` | Chrome | Horizontal overflow (`+91px`, `scrollWidth=742 > 651`) because `.category-directory-groups` kept 3 rigid tracks (`2fr 1fr 1fr`) above `650px`. | FAIL | **PASS** | `before/kategori-651x800-overflow.png` → `after/kategori-651x800.png` |
| **DEF-006** | **P3** | Static preview only (`/daftar`, `/akun/lupa-kata-sandi`, pages with `.product-metrics`, chatbot) | All | Chrome, Firefox, WebKit | `scripts/preview.mjs` allowlist omits `password-policy.js`, `/fonts/inter/{400,500}.woff2`, and `ai-chatbot.css`. Production Laravel (`@vite`) is unaffected. | Preview-only | **Preview-only (Out of scope)** | Audit JSON log |

### False Positives Filtered Out
- **`button-text-clip` on `a.logo`**: Fallback text `"planetshoes"` intentionally hidden beneath loaded `<img>` (`visibility: hidden`). Filtered in `after` script.
- **`button-text-clip` on `a "Instagram @planetshoespwt.id"` (Firefox)**: Reports `clientW=0` in Firefox for an inline footer `<a>` element with no visual clipping (`non-button-text-clip count: 0`, `scrollWidth == innerWidth`).
- **`.footer-accent` listed under `1101px` offenders**: Already clipped by `.site-footer { overflow: hidden }`; real cause was `a#open-cart.icon-button`.

---

## 3. Root Causes & Implemented Fixes

### DEF-001 & DEF-002 — Intrinsic Container Sizing for `.product-actions`
- **Root cause**: `storefront.css` and `home.css` used non-shrinking `1.25fr 1fr` / `1.32fr 1fr` tracks, `white-space: nowrap`, and stacked `.product-actions` only up to `max-width: 1100px`. Between `1101px` and `1279px` (including iPad Air landscape `1180×820`), 4-column card bodies could not fit two `nowrap` buttons with icons side by side, and disabled `STOK HABIS` buttons lacked `min-width: 0; max-width: 100%`, protruding past `.product-body` padding even at `320px`/`360px`.
- **Fixes implemented** (no global `overflow: hidden`, preserves PR #76 hover animations):
  - `resources/css/storefront.css`: Changed `.product-actions` to `minmax(0, 1.25fr) minmax(0, 1fr)` with `container-type: inline-size; container-name: product-actions`; added `min-width: 0; max-width: 100%` on `.product-actions .button`, `flex: none` on `.button-plus`, and `minmax(0, 1fr)` at `<= 650px`.
  - `resources/css/home.css`: Changed `[data-page="home"] .product-actions` to `minmax(0, 1.32fr) minmax(0, 1fr)` with container-relative font sizing `clamp(10px, 4.15cqi, 11.5px)`, `min-width: 0; max-width: 100%`, `minmax(0, 1fr)` at `<= 1100px`, and comfortable wrapping/padding (`5px 8px` / `4px 6px` on `<360px`) at `<= 650px`.
  - `resources/css/pages.css`: Changed mobile `.product-actions` to `minmax(0, 1fr)`.
  - `resources/css/section-two.css`: Added `max-width: 100%` on `.brand-products .product-card .product-actions .button`.
  - `resources/css/section-six.css`: Added `@container product-actions (max-width: 251px)` and `(max-width: 140px)` rules at the bottom of the cascade covering Home, Catalog, and Brand cards intrinsically based on actual card width.

### DEF-003 & DEF-004 — Header Fitting Refinements (`941–1100px` & `1101–1240px`)
- **Root cause**: Compact header rules at `941–1100px` and desktop rules starting at `1101px` did not leave enough slack for the active branch pill (`• Purwokerto`) inside the `Cabang` trigger, pushing `a#open-cart.icon-button` past `.header-inner`.
- **Fixes implemented** (preserving existing test invariants in `qa-regression.test.mjs` and `phase-five-qa.test.mjs`):
  - `resources/css/interactions.css`: Added refinement `@media(min-width:941px) and (max-width:1100px)` tuning logo width (`108px`), nav gaps (`8px`), icon buttons (`36px`), locale (`54px`), and branch pill padding (`2px 6px`).
  - `resources/css/section-one.css`: Added `@media (min-width: 1101px) and (max-width: 1240px)` tuning header/nav gaps (`clamp(10px, 1.4vw, 18px)`), logo width (`clamp(118px, 10.5vw, 134px)`), icon buttons (`40px`), and locale (`66px`).

### DEF-005 — `/kategori` `.category-directory-groups` Overflow (`651–940px`)
- **Root cause**: `.category-directory-groups` used rigid `2fr 1fr 1fr` tracks until `650px`, overflowing `651–760px` viewports.
- **Fixes implemented**:
  - `resources/css/categories.css`: Replaced tracks with `minmax(0, 2fr) minmax(0, 1fr) minmax(0, 1fr)`, added `min-width: 0` on `.category-directory-group`, `overflow-wrap: anywhere` on links, and stacked `.category-directory-groups` to `minmax(0, 1fr)` with 2-column inner links starting at `@media (max-width: 940px)`.

---

## 4. Final Testing Matrix (`after`)

| Route / Flow | Mobile (`320–430`) | Tablet (`768–1180`) | Boundary (`650–1279`) | Desktop (`1280–1920`) | WebKit (`27.2`) | Firefox (`162.0.1`) |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| `/` (Home) | PASS | PASS | PASS | PASS | PASS | PASS |
| `/?preview_auth=1` | PASS | PASS | PASS | PASS | NOT TESTED | NOT TESTED |
| `/katalog` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/katalog?q=sepatu` | PASS | PASS | PASS | PASS | NOT TESTED | NOT TESTED |
| `/kategori` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/brand` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/kegiatan` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/kegiatan/sunday-5k-run` | PASS | PASS | PASS | PASS | NOT TESTED | NOT TESTED |
| `/tentang` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/cabang` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/kontak` | PASS | PASS | PASS | PASS | NOT TESTED | NOT TESTED |
| `/pengaduan` | PASS | PASS | PASS | PASS | NOT TESTED | NOT TESTED |
| `/panduan-ukuran` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/keranjang` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/masuk` | PASS | PASS | PASS | PASS | PASS | PASS |
| `/daftar` | PASS | PASS | PASS (preview DEF-006) | PASS | NOT TESTED | NOT TESTED |
| `/akun/lupa-kata-sandi` | PASS | PASS | PASS (preview DEF-006) | PASS | NOT TESTED | NOT TESTED |
| `/kebijakan-privasi` | PASS | PASS | PASS | PASS | NOT TESTED | NOT TESTED |
| Interactive overlays & chatbot | PASS | PASS | PASS | PASS | PASS | NOT TESTED |
| PR #76 hover animation check | — | — | — | PASS (`translateY(-2px)`) | — | — |
| DB-backed routes (`/checkout`, `/produk/{slug}`, `/akun`, `/pesanan/{token}`, `/asisten-ai`) | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED | NOT TESTED |

---

## 5. Automated Verification Results
- `npm test` — **176/176 PASS** (includes new `tests/Frontend/responsive-qa.test.mjs`)
- `npm run test:smoke` — **1/1 PASS**
- `npm run build` — **PASS** (`1.50s`)
- `node --test tests/Browser/responsive-qa.mjs` — **PASS** across Chromium, Firefox, and WebKit (`18.3s`)
- Full Playwright multi-engine audit (`--phase after`):
  - Chromium `159.0.8154.113`: **378/378** checks, **0** issues, **0** interactive findings
  - WebKit `27.2`: **80/80** checks, **0** issues, **0** interactive findings
  - Firefox `162.0.1`: **80/80** checks, **0** layout/overflow/clip issues (only inline `.social-link` `clientW=0` quirk)

---

## 6. Before & After Evidence Screenshots
| Scenario | Before | After |
| :--- | :--- | :--- |
| Home `1180×820` (iPad Air Safari match) | `before/home-1180x820-ipad-air.png` | `after/home-1180x820-ipad-air.png` |
| Home `1279×800` (boundary 4-col) | `before/home-1279x800-cards.png` | `after/home-1279x800-cards.png` |
| Home `1280×800` (desktop 4-col) | `before/home-1280x800-desktop.png` | `after/home-1280x800-desktop.png` |
| Home `320×568` (narrow mobile) | `before/home-320x568-mobile.png` | `after/home-320x568-mobile.png` |
| Header `1101×900` (overflow boundary) | `before/header-1101x900-overflow.png` | `after/header-1101x900.png` |
| Header `941×900` (clip boundary) | `before/header-941x900-clip.png` | `after/header-941x900.png` |
| `/kategori` `651×800` (+91px overflow) | `before/kategori-651x800-overflow.png` | `after/kategori-651x800.png` |
| `/katalog` `1180×820` | `before/catalog-1180x820.png` | `after/catalog-1180x820.png` |
| `/brand` `1180×820` | `before/brand-1180x820.png` | `after/brand-1180x820.png` |
| Hover check `1280×800` (PR #76) | — | `after/hover-check-1280x800.png` |

---

## 7. Follow-Up Audit — Remaining Customer-Facing Blade Pages (2026-12-26)

> **Branch**: `fix/customer-pages-responsive-audit` (branched off `origin/main` `a14b64a` after PR #78 merge)  
> **Method**: Rendered authentic HTML from the real Blade templates (`resources/views/**/*.blade.php`) with the compiled Vite production CSS (`public/build/assets/app-*.css` & `profile-*.css`) and extreme stress data (long emails, order numbers, tracking IDs, product titles, high prices, missing image placeholders) via Playwright across Chromium, Firefox, and WebKit.  
> **Scope Transparency**: Because local PHP CLI is `8.3.33` while Composer requires `>= 8.4.1`, database/session-backed Laravel routes were audited as Blade-derived production-CSS fixtures rather than live PHP runtime responses. Physical iOS/Android hardware (Safari URL bar collapse, virtual keyboard inset) remains outside automated emulation.

### Matrix Tested
- **Engines**: Chromium (`159.0.8154.113`), Firefox (`162.0.1`), WebKit (`27.2`).
- **Viewports (15)**: `320×568`, `360×800`, `390×844`, `430×932`, `568×320`, `844×390`, `768×1024`, `820×1180`, `940×900`, `941×800`, `1024×768`, `1180×820`, `1280×800`, `1440×900`, `1920×1080`.
- **Pages/States (29)**: `/produk/{slug}` (hydrated + SSR sold-out placeholder), `/checkout`, `/checkout/masuk`, `/akun` (all 8 tabs + compact mobile orders/addresses + open ticket dialog + open delete-account modal), `/pesanan/{token}` (choose method, pending w/ open table, paid, failed/expired, tracking, detail), `/asisten-ai` (online + offline banner), `/akun/verifikasi` (OTP + open change-email), `/akun/reset-kata-sandi/{token}`, `/akun/lupa-kata-sandi` (form + confirmation), `/kegiatan/{slug}` (banner+gallery + fallback poster), `/404`, and remaining 5 policy pages (`/syarat-dan-ketentuan`, `/kebijakan-retur`, `/kebijakan-pengiriman`, `/kebijakan-cookie`, `/kebijakan-garansi`).

### Defect Inventory & Resolution Status (118 Failing Combinations → 0)

| ID | Severity | Page(s) | Viewport(s) | Engine(s) | Root Cause & Fix | Before | After |
| :--- | :--- | :--- | :--- | :--- | :--- | :--- | :--- |
| **DEF-007** | **P0** | `/checkout` | `320×568`, `360×800`, `390×844`, `430×932`, `1024×768`, `1180×820` | Chrome, Firefox, WebKit | `.checkout-promo-box` lacked `grid-template-columns: minmax(0,1fr); min-width: 0` and `.checkout-promo-row` could not wrap (`Terapkan` clipped past right edge by `+13px` Chrome, `+21px` WebKit, `+93px` Firefox). Fixed in `pages.css` (`minmax(0,1fr)`, `flex-wrap: wrap`, `input { flex: 1 1 120px; min-width: 0; width: 100% }`). | FAIL | **PASS** |
| **DEF-008** | **P2** | `/checkout/masuk` | `320×568` | Chrome | `.checkout-stepper` slightly clipped (`sw=283 > cw=273`) because `section-six.css` `padding: 22px 16px` overrode smaller padding. Fixed in `section-one.css` (`<=375px`) and `section-six.css` (`<=359px`) with compact padding/circles and `flex-wrap: wrap`. | FAIL | **PASS** |
| **DEF-009** | **P1** | `/pesanan/{token}` (tracking & open details table) | `320×568`, `360×800`, `390×844`, `430×932` | Chrome, Firefox, WebKit | `.section-one-panel` used implicit `auto` grid track pushing tracking badge/notice `+44px` past card; 6-column `.admin-table` sat directly inside `.order-items` scrolling headings/totals with it. Fixed via `grid-template-columns: minmax(0,1fr)` in `section-one.css`, `flex-wrap: wrap` on `.status-box-head`/`.section-one-status-details > div`, and dedicated `.order-table-scroll` wrapper in `orders/show.blade.php` + `pages.css`. | FAIL | **PASS** |
| **DEF-010** | **P1** | `/akun/verifikasi` | `320–430px`, `768–844px` | Chrome, Firefox, WebKit | Long email strings burst out of `.account-intro` (`+80px` at 320px, `+53px` at 768px) and `.account-layout` used rigid `1fr 1fr` tracks. Fixed in `account.css` (`minmax(0,1fr) minmax(0,1fr)`, `overflow-wrap: anywhere`, `min-width: 0`). | FAIL | **PASS** |
| **DEF-011** | **P1** | `/akun` (`#pesanan`, `#alamat`, `#pengaduan`, ticket dialog, `#keluar`) | `320–430px` | Chrome, Firefox, WebKit | Long order IDs, tracking numbers, addresses, and emails caused `+55px`–`+96px` horizontal overflow and clipped the open `.account-ticket-dialog` (`sw=374 > cw=286`). Fixed in `account-hub.css` and `phase-four.css` (`min-width: 0`, `flex-wrap: wrap`, `overflow-wrap: anywhere`, `overflow-y: auto` on dialog, full-width stacked dialog buttons `<=480px`). | FAIL | **PASS** |
| **DEF-012** | **P2** | `/kegiatan/{slug}` (fallback poster) | `320–844px` | Chrome, Firefox, WebKit | `.event-detail-layout .event-poster-title` (`75px` / `58px`) overrode `.event-visual-fallback .event-poster-title` clamp rule due to higher specificity, clipping poster text (`sw=337 > cw=213`). Fixed in `editorial.css` with scoped `.event-detail-layout .event-visual-fallback .event-poster-title` using container-relative `cqw` clamp and `overflow-wrap: anywhere`. | FAIL | **PASS** |

### Post-Fix Multi-Engine Audit Result
- Chromium `159.0.8154.113`: **0 failing routes** (all 29 fixtures × 15 viewports)
- Firefox `162.0.1`: **0 failing routes** (all 29 fixtures × 15 viewports)
- WebKit `27.2`: **0 failing routes** (all 29 fixtures × 15 viewports)
- Pairwise interactive overlap checks inside `main`: **0 overlaps** across all 3 engines

