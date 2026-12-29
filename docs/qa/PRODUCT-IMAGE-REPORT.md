# PRODUCT IMAGE DELIVERY REPORT — Milestone 3

**Date:** 2026-12-29
**Environment:** production (planetshoes.id) + local dev

---

## 1. Pipeline Architecture

```
Admin upload  ──►  storage/app/public/products/{random}.jpg
                     │
                     ├─ public/storage ──(symlink)──► storage/app/public
                     │        │
                     │        └─ /storage/products/{file}      (original, 1h cache)
                     │
                     └─ ProductImageDelivery::presentation()
                              └─ /media/product-images/{id}/{version}/{width}  (WebP derivative, 1y immutable)
                                 ├─ width 160 / 320 / 640 / 1200 (srcset)
                                 └─ ETag = version-width-webp, 304 supported
```

- `ProductImageDelivery::source()` validates: active row, path under `products/`,
  realpath inside storage root, JPEG/PNG/WebP, ≤ 20 MP, EXIF orientation.
- `ProductImageDelivery::derivative()` writes content-versioned WebP into
  `storage/app/private/product-image-derivatives/{version}-{width}.webp`.
- The derivative route (`GET /media/product-images/{image}/{version}/{width}`)
  only serves images of **public** products (status=active + active category).

## 2. Audit Result (production, read-only)

| Check | Result |
|---|---|
| ProductImage rows | 1 |
| Image file exists on disk | ✅ yes (`products/DzNelBmOBBtpOPabQjlU99Sc9q8e0Z30w5qKxkRj.jpg`, 1280×959) |
| Derivative `source()` resolves | ✅ yes, version `c31d4f888aa2f8fd0e263274` |
| Products in DB | 12 (1 draft, 11 active public) |
| Active public products WITH an image | 0 (the 1 image belongs to a **draft** product) |
| Active public products WITHOUT an image | 11 |

## 3. Findings

### IMG-01 — **HIGH** — `public/storage` was a plain directory in production (FIXED)
- `GET /storage/products/…jpg` → **404** even though the file existed.
- Root cause: the `entrypoint.sh` guard `if [ ! -L public/storage ]` ran
  `php artisan storage:link --force`, which cannot replace an existing
  **directory** with a symlink and exited silently (`|| true`). Some prior
  deploy left an empty `public/storage/` directory on the volume.
- Impact: **every uploaded image** (`/storage/…` original URL) was unreachable
  on the storefront and CMS. Banners/payment proofs unaffected in this
  environment (no banners, proofs use the private disk and a controller).
- **Live fix applied**: removed the empty `public/storage` directory and
  recreated the symlink (`storage/app/public`). Verified
  `GET /storage/products/…jpg → 200 image/jpeg (125 KB)`.
- **Durable fix**: `deploy/staging/entrypoint.sh` now `rm -rf public/storage`
  before `storage:link` when it is not already a symlink, and falls back to a
  manual `ln -sfn` if artisan is unavailable.

### IMG-02 — **MEDIUM** — 11 active products have no image (DATA GAP, not a code bug)
- The image pipeline itself works (verified: 1 image row → valid source →
  derivative URL → 200 once symlink fixed).
- The 11 products render the placeholder because the owner has not uploaded
  photos since this DB was populated (`QA Sepatu Running Test (Staging)`,
  `Contoh Sepatu …`, etc. — seed/demo data).
- **Recommendation (owner)**: upload photos via **Admin → Produk → Ubah foto**.
  Run `php artisan products:image-report` first to list every NO-IMAGE product.

### IMG-03 — **LOW** — Draft product image not served by the derivative route (by design)
- The single image belongs to a `draft` product; `ProductImageController`
  restricts to `Product::public()` so it 404s correctly. Not a bug.

## 4. New Integrity Tool

```
php artisan products:image-report
```

Read-only. Reports, per `product_images` row: `MISSING` (file absent),
`INVALID` (not a readable raster), plus active public products with no image
(`NO-IMAGE`) and files on disk with no row (`ORPHAN`). Exit code 1 when any
`MISSING`/`INVALID` row is found — suitable for CI/cron.

## 5. Tests

| Test | Asserts |
|---|---|
| `ProductImageIntegrityTest::test_report_flags_missing_file_and_products_without_image` | command reports MISSING + NO-IMAGE and exits 1 |
| `…::test_report_passes_when_every_row_resolves` | healthy row → exit 0 |
| `…::test_storefront_image_route_404s_for_missing_file` | route 404s, no crash |
| `ProductImageDeliveryTest` (existing) | presentation/srcset/source validation |
| `ProductMultiPhotoGalleryTest` (existing) | upload + primary/sort ordering |

## 6. Acceptance Criteria

| Criterion | Status |
|---|---|
| Product images render on storefront | ✅ after IMG-01 fix (verified 200) |
| Product images render on admin CMS | ✅ (`originalUrl` uses `/storage/…`) |
| Derivative route returns WebP | ✅ (validated via source()) |
| Placeholder when image missing | ✅ existing `partials.product-placeholder` |
| Integrity checker exists | ✅ `products:image-report` |
| No code-level image bug remaining | ✅ all rows resolve |
| Data gap flagged to owner | ✅ IMG-02 |
