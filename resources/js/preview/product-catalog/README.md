# TEMPORARY Figma Product Catalog & E-Commerce Preview Module

Everything inside `resources/js/preview/product-catalog/` and `public/preview/product-catalog/` is **TEMPORARY** demonstration data, state, and assets derived from the approved Figma design (`WRIPRKhhZwSr1NxxEvVTCR`) for client presentation.

## Architecture: TEMPORARY DATA — PERMANENT COMPONENTS

- **Permanent reusable components:**
  - `resources/js/components/product/ProductCard.js`
  - `resources/js/components/product/ProductGrid.js`
  - `resources/js/components/product/ProductDetail.js`
  - `resources/js/components/product/ProductImageGallery.js`
  - `resources/js/components/product/ProductVariantSelector.js`
  - `resources/js/components/product/ProductQuantitySelector.js`
  - `resources/js/components/cart/CartItem.js`
  - `resources/js/components/cart/CartSummary.js`
  - `resources/js/components/checkout/CheckoutFlow.js`
  - `resources/js/components/checkout/OrderSummary.js`
- **Temporary preview module (`resources/js/preview/product-catalog/`):**
  - `catalog.preview.config.js`: Reads `__PRODUCT_CATALOG_PREVIEW_ENABLED__` (build-time) or `document.documentElement.dataset.productCatalogPreview === 'true'`. Defaults to `false`.
  - `catalog.preview.data.js`: Static Figma-derived preview dataset (4 unique products, 8-card homepage showcase, per-size demo stock, color options, SKUs).
  - `catalog.preview.state.js`: Isolated preview shopping state using `planet_shoes_preview_cart_v1`, `planet_shoes_preview_buy_now_v1`, and `planet_shoes_preview_checkout_v1`. Never touches real `planet-shoes:cart:variants` or backend APIs.
  - `catalog.preview.provider.js`: Adapter returning preview products when enabled and empty `[]` when disabled, plus quick-view helper and `previewShoppingState`.
- **Temporary preview assets (`public/preview/product-catalog/assets/`):**
  - `morelia-neo-iv-beta.png`
  - `kanky-zen.png`
  - `kanky-story-kogyuku.png`
  - `spark-fb-ball.png`

## Safety Guarantees

1. **Disabled by default in production:** Standard `npm run build` defines `__PRODUCT_CATALOG_PREVIEW_ENABLED__ = false`, tree-shaking this folder out of `public/build/`.
2. **Real data precedence:** `resolveCatalogData()` in `resources/js/catalog.js` always renders genuine backend/embedded products first and never merges preview data with real inventory.
3. **API error safety:** When real catalog loading fails (`realError`), error UI is preserved without falling back to preview data.
4. **Transaction & storage safety:** Preview items have `isPreview: true` and are rejected by `sanitizeCart()` (`planet-shoes:cart:variants`). No real orders, emails, or payments are created.
5. **Reset demonstration state:** Call `resetAllPreviewShoppingState()` or click "Reset pratinjau belanja" / "Reset keranjang pratinjau" in Cart or Confirmation screens.

## Removal Checklist

See `docs/frontend/product-catalog-preview-handover.md` for Option A (single-flag disable) and Option B (permanent removal steps).
