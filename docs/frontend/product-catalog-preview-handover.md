# Frontend Product Catalog Preview & Backend Handover Guide

- **Project:** Planet Shoes Purwokerto (`planet_shoes_purwokerto`)
- **Branch:** `feat/figma-product-catalog-preview` (based on `main` at `9b94add`)
- **Architecture Principle:** **TEMPORARY DATA — PERMANENT COMPONENTS**
- **Default State:** Disabled (`PRODUCT_CATALOG_PREVIEW_ENABLED = false`)

---

## 1. Purpose of This Temporary Preview

This implementation provides a high-fidelity client-presentation preview of the Figma product catalog grid (`PILIHAN PLANET SHOES — Temukan langkahmu.`) and `/katalog` page while the backend database and Admin Page product management are still being connected.

All demonstration product photographs, metadata, and preview handlers are **strictly isolated** and **disabled by default in production** so Backend Developers can integrate dynamic products without hunting through components or cleaning up scattered demo logic.

---

## 2. File Classification: TEMPORARY vs PERMANENT

### TEMPORARY — Safe to Disable or Permanently Remove

| Path | Role |
|---|---|
| `public/preview/product-catalog/assets/morelia-neo-iv-beta.png` | Original Figma PNG (`2496×1113`) for Mizuno Morelia Neo IV Beta |
| `public/preview/product-catalog/assets/kanky-zen.png` | Original Figma PNG (`1920×925`) for KANKY Zen |
| `public/preview/product-catalog/assets/kanky-story-kogyuku.png` | Original Figma PNG (`1920×959`) for KANKY Story Kogyuku All Black |
| `public/preview/product-catalog/assets/spark-fb-ball.png` | Original Figma PNG (`1200×1200`) for Ortuseight Spark FB Ball |
| `resources/js/preview/product-catalog/catalog.preview.config.js` | Centralized `PRODUCT_CATALOG_PREVIEW_ENABLED` flag reader |
| `resources/js/preview/product-catalog/catalog.preview.data.js` | Isolated Figma sample product metadata (`4` unique items, `8`-card homepage showcase) |
| `resources/js/preview/product-catalog/catalog.preview.provider.js` | Isolated preview data provider, safe quick-view modal renderer, and non-transactional toast handler |
| `resources/js/preview/product-catalog/README.md` | Module-level temporary preview notice |
| `tests/Frontend/product-catalog-preview.test.mjs` | Automated tests for preview Scenarios A–F |
| `docs/frontend/product-catalog-preview-handover.md` | This temporary handover guide |
| `storefront.js` `[TEMPORARY PREVIEW HOOK START..END]` | 6-line dynamic import guarded by `__PRODUCT_CATALOG_PREVIEW_ENABLED__` |
| `scripts/preview.mjs` `[TEMPORARY PREVIEW CONFIG/FLAG]` + preview asset routes | Local Node preview server toggle (`--product-preview`) |

### PERMANENT — Required for the Real Product Catalog

| Path | Role |
|---|---|
| `resources/js/components/product/ProductCard.js` | Reusable, data-source-independent product card (`createProductCard`) |
| `resources/js/components/product/ProductGrid.js` | Reusable, data-source-independent product grid (`renderProductGrid`) |
| `resources/js/catalog.js` | `normalizeProduct()`, `resolveCatalogData()`, `filterProducts()`, `sanitizeCart()`, `cartTotals()`, `rupiah` |
| `resources/js/storefront.js` | Storefront orchestrator (outside the single delimited `[TEMPORARY PREVIEW HOOK]`) |
| `resources/js/language.js` | Bilingual `ID ↔ EN` translation dictionary |
| `resources/css/storefront.css`, `resources/css/home.css`, `resources/css/pages.css` | Permanent responsive grid (`4×2` desktop, `2×4` mobile), badges, swatches, `STOK HABIS`, quick-view modal, and error state styles |
| `vite.config.js` | Injects `__PRODUCT_CATALOG_PREVIEW_ENABLED__` (defaults to `false`, enabling Rollup dead-code elimination) |

---

## 3. Figma Asset Mapping (`WRIPRKhhZwSr1NxxEvVTCR`)

Inspected frame `21:110` (`Planet Shoes — Beranda · Clean retail 1`):

| Figma Card Node | Image Node | Original Asset Name | Exported Preview File | Sample Product | Display Positions |
|---|---|---|---|---|---|
| `21:242`, `21:366`, `21:390` | `21:244` | `7152d6f46c9aeab5.png` | `morelia-neo-iv-beta.png` | `Morelia Neo IV Beta,` (`MIZUNO · Sepak Bola`) | Homepage slots `1, 5, 7`; `/katalog` slot `1` |
| `21:266`, `21:414`, `21:438` | `21:268` | `713b9095e664ca42.png` | `kanky-zen.png` | `KANKY Zen` (`KANKY · Running`) | Homepage slots `2 (-10), 6 (-10%), 8 (-10%)`; `/katalog` slot `2` |
| `21:291` | `21:293` | `14d14f2678ff9b79.png` | `kanky-story-kogyuku.png` | `KANKY Story Kogyuku ALL Balck` (`KANKY · Lifestyle`, `STOK HABIS`) | Homepage slot `3`; `/katalog` slot `3` |
| `21:311` | `21:313` | `21b863431677db48.png` | `spark-fb-ball.png` | `Spark FB Ball` (`ORTUSEIGHT · Aksesoris`, `-20%` dark tag, `+` quick-view) | Homepage slot `4`; `/katalog` slot `4` |

---

## 4. Permanent Product Data Interface & Backend Integration

`normalizeProduct(raw)` in `resources/js/catalog.js` accepts **either** normalized frontend objects or serialized Laravel `App\Models\Product` payloads (with `brand`, `category`, `variants`, and `primary_image`):

- `id` / `slug` → product URL `/produk/{slug}`
- `name` → card title
- `brand` or `brand.name` → brand label
- `category` or `category.name` → category label
- `imageUrl` or `primary_image` → if relative path (e.g. `products/samba-og.webp` stored by `Admin\ProductController::storeImage` on Laravel `public` disk), automatically resolves to `/storage/products/samba-og.webp`; full URLs or leading `/` paths are preserved verbatim.
- `price` or `starting_price` → current sale price (`Number`)
- `oldPrice` or `starting_compare_at_price` → strikethrough original price (hidden when `<= price`)
- `discount` or `discount_percent` → discount ribbon/tag text
- `soldOut` or `is_sold_out` → renders `STOK HABIS` overlay and disables purchase buttons
- `sizes` or `variants[].size` → available sizes
- `swatches` or `variants[].color` (hex `#rrggbb`) → color dots

### Precedence Rules in `resolveCatalogData()`
1. **Error (`realError` truthy):** Returns `source: 'error'`, `items: []`. Never falls back to preview data.
2. **Real Data (`realProducts.length > 0`):** Filters out any `isPreview === true` item and renders real products exclusively (`source: 'real'`).
3. **Preview (`previewProvider` active & real data empty):** Renders preview items (`isPreview: true`). Preview items are blocked from `sanitizeCart()` and never enter `localStorage`, orders, checkout, or SEO structured data/sitemaps.
4. **Empty (`source: 'empty'`):** Renders the standard `"Katalog sedang disiapkan"` empty state.

### Minimal Steps to Connect Real Database Products
1. In Blade (`home.blade.php` / `catalog.blade.php`), pass serialized `$featuredProducts` / `$products` into `<script id="catalog-data" type="application/json">@json($products)</script>` (or `window.__PLANET_SHOES_CATALOG__`), or fetch from a future storefront API endpoint and pass the result to `resolveCatalogData({ realProducts, realError })`.
2. Ensure `PRODUCT_CATALOG_PREVIEW_ENABLED` remains unset/`false` in production (Option A) or delete the temporary preview files (Option B).

---

## 5. Client Presentation Commands & Feature Flag Usage

- **Local Preview URL:** `http://127.0.0.1:4173`
- **Start Client Presentation Mode (Preview Enabled):**
  ```bash
  npm run preview:client
  # or: node scripts/preview.mjs --product-preview
  ```
- **Start Normal Website Mode (Preview Disabled — Default):**
  ```bash
  npm run preview
  # or: node scripts/preview.mjs
  ```
- **Vite Production Build (Preview Excluded Automatically):**
  ```bash
  npm run build
  ```
- **Vite Client-Preview Build (Optional):**
  ```bash
  PRODUCT_CATALOG_PREVIEW_ENABLED=true npm run build
  ```

### Safe Demonstration Interactions Available
- Homepage (`/`): 4×2 Figma grid (`8` cards), category tabs (`Semua Produk`, `Running`, `Lifestyle`, `Sepak Bola`, `Aksesoris`, empty category tabs), sort dropdown (`Pilihan kami`, `Harga terendah`, `Harga tertinggi`), Spark FB Ball `+` quick-view modal (`#photo-dialog`), and safe `+ Tambah Keranjang` / `Beli Sekarang` preview toast (cart count stays `0`; nothing is saved to `localStorage` or sent to any backend).
- Catalog (`/katalog`): `4` unique Figma products with brand, category, size, price-range, search, and sort controls.

---

## 6. Cleanup & Removal Options

### Option A — Disable Preview (Zero Code Deletion)
- Run `npm run preview` (without `--product-preview`) and do not set `PRODUCT_CATALOG_PREVIEW_ENABLED=true`.
- Default `npm run build` compiles with `__PRODUCT_CATALOG_PREVIEW_ENABLED__ = false`, causing Rollup to omit the preview provider chunk and all sample product strings/assets from `public/build/assets/`.
- `scripts/preview.mjs` omits `data-product-catalog-preview` and returns `404` for `/preview/product-catalog/*` and `/resources/js/preview/product-catalog/*`.

### Option B — Permanently Remove Preview (Minimal Checklist)
1. Delete directory `public/preview/product-catalog/` (and empty `public/preview/` if empty).
2. Delete directory `resources/js/preview/product-catalog/` (and empty `resources/js/preview/` if empty).
3. Delete `tests/Frontend/product-catalog-preview.test.mjs` and `docs/frontend/product-catalog-preview-handover.md`.
4. In `resources/js/storefront.js`, replace the block between `// [TEMPORARY PREVIEW HOOK START]` and `// [TEMPORARY PREVIEW HOOK END]` with `const previewProviderPromise = Promise.resolve(null);` (or simplify `renderHome` / `renderCatalog` synchronously).
5. In `scripts/preview.mjs`, remove the `[TEMPORARY PREVIEW CONFIG]` / `[TEMPORARY PREVIEW FLAG]` blocks and the two `else if (previewEnabled && ...)` preview routes; optionally remove `"preview:client"` from `package.json`.
6. Run `npm test`, `npm run test:smoke`, and `npm run build`.

---

## 7. Verification Summary (Scenarios A–F)

- **Scenario A (Client Preview Enabled):** `8` homepage cards (`2×4` mobile, `3×3` tablet `768px`, `4×2` desktop `1024px–1920px`), all `4` original Figma PNGs served with valid headers, `/katalog` renders `4` unique items, quick-view and safe toast verified in Chrome `159.0.8154.59` & Edge `159.0.4402.55` across `360px–1920px` with `0` overflows/errors.
- **Scenario B (Normal Website / Preview Disabled):** `0` `.product-card` items, `"Katalog sedang disiapkan"` empty state active, `0` network requests to `/preview/product-catalog/`, preview URLs return `404`.
- **Scenario C (Real Data Priority):** Controlled Laravel `Product` payload verified via `resolveCatalogData`; real data renders exclusively (`source: 'real', isPreview: false`) with zero preview merging.
- **Scenario D (API Failure):** `realError` returns `source: 'error', items: []` and surfaces error messaging without falling back to preview items.
- **Scenario E (Isolated Permanent Removal):** Tested in an isolated temp copy with all temporary preview directories, tests, and delimited hooks removed → `52/52` unit tests, `1/1` smoke check, and Vite production build (`1.33s`) passed cleanly.
- **Scenario F (Default Production Build):** `npm run build` (`vite v7.3.8`, `1.30s`) produced `0` `catalog.preview.*` chunks and `0` preview product string matches in `public/build/assets/*`.

### Known Limitations
- Firefox and Playwright's Node WebKit runner are not installed on this local host; browser verification ran on Google Chrome `159.0.8154.59` and Microsoft Edge `159.0.4402.55`.
- Live PHP 8.4 + MySQL 8.4 Admin Page product creation and `/checkout` server rendering remain outside the strictly frontend-only scope of this task.
