# Frontend Product Catalog & Backend Integration Handover Guide

- **Project:** Planet Shoes Purwokerto (`planet_shoes_purwokerto`)
- **Branch:** `chore/remove-product-catalog-preview` (based on `origin/main` at `5ea7228`)
- **Status:** **Temporary Figma product preview permanently removed.** Frontend now renders real catalog data exclusively and falls back to the approved empty/error states when no genuine products are connected.
- **Scope:** Frontend-only. Zero modifications to Laravel controllers, models, routes, migrations, seeders, Admin Page, or backend checkout (`resources/views/checkout.blade.php`).

---

## 1. Removed Temporary Preview Implementation

All temporary presentation assets, datasets, simulation state, routes, and configuration introduced for client preview have been permanently deleted:

| Removed Path / Reference | What Was Removed |
|---|---|
| `public/preview/product-catalog/assets/*.png` | Temporary Figma product PNGs (`morelia-neo-iv-beta.png`, `kanky-zen.png`, `kanky-story-kogyuku.png`, `spark-fb-ball.png`) |
| `resources/js/preview/product-catalog/catalog.preview.config.js` | Preview flag configuration |
| `resources/js/preview/product-catalog/catalog.preview.data.js` | Temporary Figma sample product dataset (`Morelia Neo IV Beta,`, `KANKY Zen`, `KANKY Story Kogyuku ALL Balck`, `Spark FB Ball`, `Samba OG` references) and `PREVIEW_PRODUCT_SLUGS` |
| `resources/js/preview/product-catalog/catalog.preview.state.js` | Simulated cart, Buy-Now, checkout step persistence, and `PS-DEMO-*` code generator |
| `resources/js/preview/product-catalog/catalog.preview.provider.js` | Temporary preview catalog adapter and `"Foto produk"` preview modal metadata helper |
| `resources/js/preview/product-catalog/README.md` | Obsolete preview module documentation |
| `resources/views/preview/checkout.blade.php` | Temporary frontend-only `#checkout-preview-page` template |
| `tests/Frontend/product-catalog-preview.test.mjs`, `tests/Frontend/ecommerce-preview-flow.test.mjs` | Obsolete preview-only unit tests (replaced by `tests/Frontend/catalog-integration-readiness.test.mjs`) |
| `vite.config.js`, `scripts/preview.mjs`, `scripts/prerender.mjs`, `vercel.json`, `package.json` | Removed `PRODUCT_CATALOG_PREVIEW_ENABLED`, `__PRODUCT_CATALOG_PREVIEW_ENABLED__`, `--product-preview`, `data-product-catalog-preview`, `preview:client`, `build:vercel:plain`, `/preview/*` headers, and preview route handlers (`/produk/preview-*`, temporary `/checkout`) |
| `resources/css/home.css`, `resources/css/pages.css` | Removed unused `#photo-preview.is-product-preview`, `.photo-preview-*`, `.detail-preview-badge`, `.cart-preview-reset`, `.demo-badge`, and `.sim-success-badge` |

---

## 2. Preserved Permanent Frontend Components

All permanent reusable components, responsive grids, motion tokens, and styles remain intact and ready for real backend/Admin data:

| File | Reusable Role |
|---|---|
| `resources/js/catalog.js` | `normalizeProduct()`, `resolveCatalogData()`, `filterProducts()`, `sanitizeCart()`, `cartTotals()`, `cleanupLegacyPreviewStorage()` |
| `resources/js/storefront.js` | Storefront orchestrator reading genuine data only and cleaning legacy preview storage on load |
| `resources/js/components/product/ProductCard.js` | Reusable product card with discount/sold-out badges, color swatches, direct link to `/produk/{slug}`, and dual action links |
| `resources/js/components/product/ProductGrid.js` | Reusable grid renderer |
| `resources/js/components/product/ProductDetail.js` | Reusable Product Detail layout (breadcrumbs, gallery, variant selector, qty stepper, cart/buy actions, info tabs) |
| `resources/js/components/product/ProductImageGallery.js` | Reusable product media display, sale pill / sold badge, thumbnail + zoom dialog trigger |
| `resources/js/components/product/ProductVariantSelector.js` | Reusable color swatches, size radio grid with unavailable/sold-out states, live stock status, size guide trigger |
| `resources/js/components/product/ProductQuantitySelector.js` | Reusable stock-bounded quantity stepper (`1..max`) |
| `resources/js/components/cart/CartItem.js` | Reusable cart row with variant meta, quantity controls, itemized discount pricing, remove button |
| `resources/js/components/cart/CartSummary.js` | Reusable cart summary sidebar (`checkoutEnabled` toggleable; WhatsApp/info fallback when checkout backend is not yet connected) |
| `resources/js/components/checkout/OrderSummary.js` | Reusable order/payment summary sidebar (accepts dynamic items, totals, shipping cost, promo callback, submit action) |
| `resources/js/components/checkout/CheckoutFlow.js` | Reusable 3-step checkout UI (`Keranjang → Pengiriman → Pembayaran`) driven by injected `shippingOptions`, `paymentOptions`, and `onSubmitOrder` |
| `resources/views/product.blade.php`, `cart.blade.php`, `checkout.blade.php` | Permanent storefront templates (`checkout.blade.php` wired to Laravel `CheckoutController` was untouched) |
| `resources/css/storefront.css`, `home.css`, `pages.css`, `navigation.css`, `interactions.css`, `account.css`, `language.css`, `categories.css`, `editorial.css` | Permanent design system, responsive breakpoints, accessibility focus styles, and motion tokens |

---

## 3. Existing Backend Data Integration Contract

`resources/js/storefront.js` reads real catalog and product payloads from any of these existing integration hooks without modifying component code:

1. **Catalog & Home Grids:**
   - `window.__PLANET_SHOES_CATALOG__` (Array of serialized product objects), OR
   - `<script id="catalog-data" type="application/json">...</script>` embedded in Blade.
2. **Product Detail Page (`/produk/{slug}`):**
   - `window.__PLANET_SHOES_PRODUCT__` or `<script id="product-data" type="application/json">` (single product object), falling back to matching `id`/`slug` inside the loaded catalog array.
3. **Catalog Error Signal:**
   - `window.__PLANET_SHOES_CATALOG_ERROR__` (renders `Katalog gagal dimuat` without ever substituting mock products).
4. **Laravel Payload Normalization (`normalizeProduct(raw)` in `resources/js/catalog.js`):**
   - Identifiers: `id`, `slug`, `sku` (or `code`)
   - Copy & Taxonomy: `name`, `description`, `details`, `shippingNote`, `brand` (`brand.name`), `category` (`category.name`)
   - Images: `imageUrl` (absolute URL) or `primary_image` (relative Laravel storage paths automatically resolve to `/storage/<path>`)
   - Pricing: `price` (or `starting_price`), `oldPrice` (or `starting_compare_at_price`), `discount` (or `discount_percent` -> `−{n}%`)
   - Availability & Variants: `soldOut` (or `is_sold_out`), `sizes`, `sizeStock`, `colorOptions`, `swatches`, and `variants` array (`{ size, color, color_name, stock, price, compare_at_price, is_active }`)

### Empty, Loading, Filtered & Error Behavior

- **Empty genuine catalog (`items.length === 0`, no error):** Displays approved `"Katalog sedang disiapkan"` state with zero placeholder cards.
- **Active filter/search with zero matches:** Displays `"Produk tidak ditemukan"` with reset action.
- **Fetch/server error (`window.__PLANET_SHOES_CATALOG_ERROR__`):** Displays `"Katalog gagal dimuat"` — never falls back to demo data.

---

## 4. Returning Visitor Browser Storage Cleanup

On page initialization (`resources/js/storefront.js`), `cleanupLegacyPreviewStorage()` runs safely (without calling `localStorage.clear()` or `sessionStorage.clear()`):

- Removes only obsolete temporary preview keys:
  - `planet_shoes_preview_cart_v1` (`localStorage`)
  - `planet_shoes_preview_buy_now_v1` (`sessionStorage`)
  - `planet_shoes_preview_checkout_v1` (`sessionStorage`)
- Filters any `preview-*` product IDs out of `planet-shoes:cart:variants` while leaving genuine product items untouched.
- Strictly preserves `planet_shoes_preferred_branch`, `planet-shoes:language`, user session/auth keys, and notice dismissal state.

---

## 5. Remaining Backend & SEO Remediation Requirements

### Remaining Backend / Admin Page Work (Not Implemented in Frontend Scope)
1. **Product Catalog Serialization:** Expose active `App\Models\Product` records (with `brand`, `category`, `variants.inventory`, `images`) from `HomeController` into `#catalog-data` / `window.__PLANET_SHOES_CATALOG__` and `#product-data` / `window.__PLANET_SHOES_PRODUCT__` on `home`, `catalog`, and `product` views, plus real product image files under `storage/app/public/` linked to `public/storage`.
2. **Live Cart / Checkout Wiring:** Wire `#cart-page` and `resources/views/checkout.blade.php` to Laravel's `CartController` / `CheckoutController` endpoints (`POST /keranjang/items`, `POST /checkout/shipping-rates`, `POST /checkout`).

### SEO & Deployed Preview Remediation (`https://planet-shoes-purwokerto-zeta.vercel.app/`)
- Deleting preview files from this repository does **not** automatically update an already-deployed host or purge search engine caches until the updated branch is deployed.
- Previously prerendered Vercel client-preview builds served `noindex, nofollow` and `Disallow: /` in `robots.txt` alongside empty `sitemap.xml`, minimizing search indexation risk.
- **Recommended remediation once merged & redeployed:**
  1. Trigger a fresh Vercel production deployment from `main` (which runs updated `npm run build:vercel` with zero preview product pages and `404` on `/produk/preview-*` and `/checkout`).
  2. Verify `/produk/preview-*`, `/preview/product-catalog/*`, and `/checkout` return HTTP `404` on `https://planet-shoes-purwokerto-zeta.vercel.app/`.
  3. If any preview URL (`*/produk/preview-*`) was manually submitted or cached in Google Search Console, verify `404` status via Search Console URL Inspection and request removal/recrawl if needed.

---

## 6. Verification Summary

- **`npm test`:** `56/56` tests passing across `10` test files (`tests/Frontend/*.test.mjs`).
- **`npm run test:smoke`:** `1/1` passing (`tests/Smoke/preview-http.mjs`).
- **`npm run test:vercel`:** `1/1` passing (`tests/Smoke/prerender-dist.mjs`, verifying all static routes prerender cleanly with zero preview artifacts or Blade leftovers).
- **`npm run build`:** Vite production build succeeded in `2.11s` with zero temporary product data/assets in `public/build/assets/`.
- **Real Browser QA (Google Chrome & Microsoft Edge via CDP):**
  - Scenarios A (empty catalog + `404` on obsolete preview URLs), B (dynamic Laravel-shaped fixture rendering + cart badge), C (returning preview visitor storage cleanup preserving branch/language/session keys), D (`prefers-reduced-motion: reduce` + navbar interaction), and `24` responsive viewport checks per browser (`360px–1920px` across `/`, `/katalog`, `/keranjang`) passed with `0` console errors, `0` page errors, `0` unsolicited failed requests, and `0` horizontal overflow.
  - *Environment note:* Firefox, Playwright WebKit, and a live PHP 8.4 / MySQL 8.4 runtime were not present in this local test environment, and Admin Page backend integration remains pending Laravel controller/database wiring.
