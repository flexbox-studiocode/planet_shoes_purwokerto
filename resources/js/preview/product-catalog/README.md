# Temporary Figma Product Catalog Preview

**Status:** TEMPORARY — Isolated client-presentation module. Disabled by default (`PRODUCT_CATALOG_PREVIEW_ENABLED=false`).

## Files Belonging to This Temporary Preview
- `public/preview/product-catalog/assets/` — Original Figma PNG product photographs (`morelia-neo-iv-beta.png`, `kanky-zen.png`, `kanky-story-kogyuku.png`, `spark-fb-ball.png`).
- `resources/js/preview/product-catalog/catalog.preview.config.js` — Centralized feature flag (`PRODUCT_CATALOG_PREVIEW_ENABLED`).
- `resources/js/preview/product-catalog/catalog.preview.data.js` — Static Figma sample product metadata (`FIGMA_PREVIEW_CATALOG_ITEMS`, `FIGMA_HOMEPAGE_PREVIEW_SHOWCASE`).
- `resources/js/preview/product-catalog/catalog.preview.provider.js` — Isolated preview provider + safe non-transactional quick-view and toast handlers.

## Disable vs Remove
- **Disable:** Omit `--product-preview` / keep `PRODUCT_CATALOG_PREVIEW_ENABLED=false` (default).
- **Permanently Remove:** See `docs/frontend/product-catalog-preview-handover.md`.
