// TEMPORARY — Safe to remove once dynamic Admin catalog integration is ready.
export const PRODUCT_CATALOG_PREVIEW_FLAG = 'PRODUCT_CATALOG_PREVIEW_ENABLED';

export function isProductCatalogPreviewEnabled(doc = typeof document !== 'undefined' ? document : null) {
  if (typeof __PRODUCT_CATALOG_PREVIEW_ENABLED__ !== 'undefined') {
    return Boolean(__PRODUCT_CATALOG_PREVIEW_ENABLED__);
  }
  return doc?.documentElement?.dataset?.productCatalogPreview === 'true';
}
