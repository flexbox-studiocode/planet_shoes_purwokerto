# Frontend Product Catalog & E-Commerce Flow Preview Handover Guide

- **Project:** Planet Shoes Purwokerto (`planet_shoes_purwokerto`)
- **Branch:** `feat/figma-ecommerce-preview-flow` (based on `origin/main` at `b23b3be`)
- **Architecture Principle:** **TEMPORARY DATA — PERMANENT COMPONENTS**
- **Default State:** Disabled (`PRODUCT_CATALOG_PREVIEW_ENABLED = false`)

---

## 1. Purpose of This Temporary Preview

This implementation provides a high-fidelity, end-to-end client-presentation preview of the Planet Shoes customer shopping journey aligned with Figma (`WRIPRKhhZwSr1NxxEvVTCR`):

1. **Product Discovery** (`/` Homepage & `/katalog` Catalog with category/brand/size/price/sort filters)
2. **Product Detail Page** (`/produk/{slug}` with gallery thumbnails + zoom, color swatches, per-size stock & unavailable states, quantity selector, `Tambah ke keranjang`, `Beli sekarang`, info tabs)
3. **Demonstration Cart** (`/keranjang` with isolated preview cart state, quantity editing, removal, and `Lanjut checkout`)
4. **Buy-Now Flow** (`/produk/{slug}` → `Beli sekarang` → `/checkout?mode=buy-now` without polluting the demonstration cart)
5. **Frontend Checkout & Payment Simulation** (`/checkout` 3-step stepper `Keranjang → Pengiriman → Pembayaran` → `Menunggu pembayaran (DEMO)` → `Pembayaran diterima (SIMULASI BERHASIL)`)

All temporary demonstration photographs, datasets, preview routes, and preview storage namespaces are **strictly isolated** and **disabled by default in production** so Backend Developers can integrate real Laravel models and Admin CRUD without removing scattered hardcoded data or editing permanent UI components.

---

## 2. Figma-to-Implementation Mapping (`WRIPRKhhZwSr1NxxEvVTCR`)

| Figma Frame Name | Figma Node ID | Route / Surface | Status | Implementation Notes |
|---|---|---|---|---|
| `Planet Shoes — Beranda · Clean retail 1` | `21:110` (Desktop 1280) / `21:11940` (Mobile 390) | `/` | Implemented | Cards navigate directly to `/produk/{slug}`; optional `+` quick-view kept only on `Spark FB Ball`. |
| `01–04 — Katalog & Kategori` | `21:2383` / `21:12346` | `/katalog` | Implemented | Filterable 4-item preview dataset; all product cards link to `/produk/{slug}`. |
| `04 — Produk · stok & beli sekarang` / `05 — Detail produk & ukuran` | `21:1117`, `21:3278` (Desktop) / `21:13333`, `21:12594` (Mobile) | `/produk/{slug}` | Implemented | Gallery, zoom modal trigger, color swatches, EU/One size buttons with out-of-stock states, stock note, qty selector, `Tambah ke keranjang`, `Beli sekarang`, info tabs. |
| `05 / 06 — Keranjang berisi` & `28 — Keranjang kosong` | `21:1279`, `21:3430`, `21:5572` (Desktop) / `21:13478`, `21:12739`, `21:14417` (Mobile) | `/keranjang` | Implemented | Figma reminder banner, `Lihat panduan ukuran`, itemized discount breakdown, `Lanjut checkout` CTA, empty cart fallback. |
| `07 — Checkout · pengiriman` | `21:1459`, `21:3535` (Desktop) / `21:13592`, `21:14728` (Mobile) | `/checkout` (Step 2) | Implemented (Preview Only) | Validated recipient & address form, Figma shipping methods (`Reguler Rp20.000`, `JNE`, `Pengiriman khusus Planet Shoes`), preferred branch reflection, `Pesananmu` summary. |
| `08 — Checkout · Pembayaran` | `21:1622`, `21:3691` (Desktop) / `21:14929`, `21:12854` (Mobile) | `/checkout` (Step 3) | Implemented (Preview Only) | Recipient summary box (`Ubah` back to Step 2 preserving form state), `Virtual Account BCA`, `QRIS`, `GoPay`, confirmation checkbox, `Buat pesanan contoh`. |
| `09 — Menunggu pembayaran` | `21:1740`, `21:3810` (Desktop) / `21:13770` (Mobile) | `/checkout?step=waiting` | Implemented (Preview Only) | `DEMO` badge, copyable demo payment code, `Cara membayar` steps, `Periksa status pembayaran (Simulasi)`. |
| `10 — Pembayaran diterima` | `21:1818`, `21:3892` (Desktop) / `21:13863`, `21:13956` (Mobile) | `/checkout?step=confirmed` | Implemented (Preview Only) | `SIMULASI BERHASIL` badge, `PS-DEMO-...` order reference, item & total recap, `Lanjut belanja`, `Reset pratinjau belanja`. |

---

## 3. File Classification: TEMPORARY vs PERMANENT

### TEMPORARY — Safe to Disable or Permanently Remove

| Path / Section | Role |
|---|---|
| `public/preview/product-catalog/assets/*.png` | Original Figma product PNGs (`morelia-neo-iv-beta.png`, `kanky-zen.png`, `kanky-story-kogyuku.png`, `spark-fb-ball.png`) |
| `resources/js/preview/product-catalog/catalog.preview.config.js` | Centralized `PRODUCT_CATALOG_PREVIEW_ENABLED` flag reader |
| `resources/js/preview/product-catalog/catalog.preview.data.js` | Figma sample products (`sku`, `colorOptions`, `sizeStock`, descriptions) + `PREVIEW_PRODUCT_SLUGS` |
| `resources/js/preview/product-catalog/catalog.preview.state.js` | Isolated preview cart (`planet_shoes_preview_cart_v1`), Buy-Now (`planet_shoes_preview_buy_now_v1`), and checkout (`planet_shoes_preview_checkout_v1`) state |
| `resources/js/preview/product-catalog/catalog.preview.provider.js` | Adapter exposing preview catalog, quick-view helper, and `previewShoppingState` |
| `resources/js/preview/product-catalog/README.md` | Preview isolation documentation |
| `resources/views/preview/checkout.blade.php` | Presentation-only shell for preview `/checkout` (does not alter Laravel `resources/views/checkout.blade.php`) |
| `tests/Frontend/product-catalog-preview.test.mjs` | Preview catalog isolation & precedence tests |
| `tests/Frontend/ecommerce-preview-flow.test.mjs` | E-commerce routes, cart/buy-now isolation, and component clean-room tests |
| `docs/frontend/product-catalog-preview-handover.md` | This handover guide |
| `resources/js/storefront.js` (`[TEMPORARY PREVIEW HOOK]`, `[TEMPORARY PREVIEW CHECKOUT HOOK]`) | Guarded dynamic imports of preview provider (tree-shaken by Rollup in production build) |
| `scripts/preview.mjs` (`[TEMPORARY PREVIEW CONFIG/FLAG/ROUTE/ASSET ROUTE]`) | Local Node preview server toggle (`--product-preview`) & preview route handlers |

### PERMANENT — Keep for Real Backend & Admin Integration

| Path | Role |
|---|---|
| `resources/js/components/product/ProductCard.js` | Reusable product card navigating to `/produk/{slug}` |
| `resources/js/components/product/ProductGrid.js` | Reusable product grid renderer |
| `resources/js/components/product/ProductDetail.js` | Reusable Product Detail layout, price banner, actions & tabs |
| `resources/js/components/product/ProductImageGallery.js` | Reusable square image gallery, discount/sold-out badges, zoom trigger |
| `resources/js/components/product/ProductVariantSelector.js` | Reusable color swatches, size selector, per-size stock indicator, size guide button |
| `resources/js/components/product/ProductQuantitySelector.js` | Reusable quantity stepper bounded by available stock (`1..stock`) |
| `resources/js/components/cart/CartItem.js` | Reusable cart line item with stepper, price/discount display, remove action |
| `resources/js/components/cart/CartSummary.js` | Reusable cart summary sidebar |
| `resources/js/components/checkout/CheckoutFlow.js` | Reusable 3-step shipping, payment & confirmation UI |
| `resources/js/components/checkout/OrderSummary.js` | Reusable checkout order/payment summary sidebar |
| `resources/js/catalog.js` | `normalizeProduct()`, `resolveCatalogData()`, `filterProducts()`, `sanitizeCart()`, `cartTotals()` |
| `resources/js/storefront.js` | Permanent storefront orchestrator |
| `resources/views/product.blade.php`, `cart.blade.php`, `checkout.blade.php` | Permanent storefront templates (Laravel `checkout.blade.php` left completely untouched) |
| `resources/css/pages.css`, `home.css`, `storefront.css` | Permanent responsive styling and motion design tokens |
| `vite.config.js` | Defines `__PRODUCT_CATALOG_PREVIEW_ENABLED__` (defaults to `false`) |

---

## 4. Isolated Demonstration State & Transaction Safety

All demonstration shopping interactions use separate storage keys and never interact with real shopping cart storage or backend endpoints:

- **Preview Cart (`localStorage`):** `planet_shoes_preview_cart_v1`
- **Preview Buy Now (`sessionStorage`):** `planet_shoes_preview_buy_now_v1`
- **Preview Checkout Form/Step (`sessionStorage`):** `planet_shoes_preview_checkout_v1`
- **Genuine Cart (`localStorage`, Untouched):** `planet-shoes:cart:variants` (`sanitizeCart()` explicitly rejects any `isPreview === true` record)

### Reset Preview State
- Click **"Reset keranjang pratinjau"** on `/keranjang` or **"Reset pratinjau belanja"** on the simulation confirmation screen.
- Or run `resetAllPreviewShoppingState()` from `catalog.preview.state.js` / clear the three keys above in browser storage.

---

## 5. Future Admin Page & Backend Integration Contract

`normalizeProduct(raw)` in `resources/js/catalog.js` accepts serialized Laravel `App\Models\Product` payloads cleanly:

- `id` / `slug`, `sku` (`code`), `name`, `description`, `details`, `shippingNote`
- `brand` / `brand.name`, `category` / `category.name`
- `imageUrl` / `primary_image` (relative Laravel storage paths automatically resolve to `/storage/...`)
- `price` (`starting_price`), `oldPrice` (`starting_compare_at_price`), `discount` / `discount_percent`
- `soldOut` (`is_sold_out`), `sizes`, `variants` (`{ size, color, color_name, stock, price, compare_at_price, is_active }`)
- When `realProducts` has items, `resolveCatalogData()` exclusively serves real inventory (`source: 'real'`). When `realError` is truthy, preview data is never shown as a fallback.
- On Laravel's live `/produk/{slug}`, `/keranjang`, and `/checkout`, Backend Developers only need to serialize real catalog/product JSON (`window.__PLANET_SHOES_CATALOG__` or `<script id="catalog-data">`) and disable/remove the isolated preview module below.

---

## 6. Commands, Cleanup Options & Scenario E Verification

### Client Presentation Commands
- **Start client preview:** `npm run preview:client` (or `node scripts/preview.mjs --product-preview`) → open `http://127.0.0.1:4173`
- **Start normal empty catalog (default):** `npm run preview` → all preview product & checkout routes return `404`
- **Production Vite build (excludes preview assets & code automatically):** `npm run build`

### Option A — Disable Preview (Recommended Before Full Removal)
Ensure `PRODUCT_CATALOG_PREVIEW_ENABLED` is unset/`false` and run `npm run preview` / `npm run build`. Rollup dead-code-eliminates all preview imports, producing `0` preview strings or chunks in `public/build/assets/`.

### Option B — Permanently Remove Preview
1. Delete `public/preview/` and `resources/js/preview/`.
2. Delete `resources/views/preview/` (`checkout.blade.php`), `tests/Frontend/product-catalog-preview.test.mjs`, `tests/Frontend/ecommerce-preview-flow.test.mjs`, and `docs/frontend/product-catalog-preview-handover.md`.
3. In `resources/js/storefront.js`, delete the blocks delimited by `// [TEMPORARY PREVIEW HOOK START..END]` and `// [TEMPORARY PREVIEW CHECKOUT HOOK START..END]`.
4. In `scripts/preview.mjs`, delete blocks delimited by `// [TEMPORARY PREVIEW ... START..END]`.
5. Run `npm test`, `npm run test:smoke`, and `npm run build`.

### Known Environment Limits
- Firefox and Playwright's Node WebKit runner are not installed on this local machine; real-browser verification ran on Google Chrome `159.0.8154.59` and Microsoft Edge `159.0.4402.55` across `360px–1920px`.
- PHP 8.4 / MySQL 8.4 runtime and Admin CRUD integration were intentionally kept out of this strictly frontend-only scope.
