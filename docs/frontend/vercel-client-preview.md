# Vercel Client Preview Deployment

Frontend-only static hosting of the Planet Shoes Purwokerto storefront on Vercel.
No PHP, no Laravel runtime, no MySQL, no API, no secrets.

## How it works

The storefront views are Blade templates that are normally rendered by Laravel.
This deployment renders them at build time without PHP by reusing the same
"Blade-lite" renderer the local `npm run preview` server uses:

1. `vite build` — production CSS/JS bundle (also still used by Laravel).
2. `node scripts/prerender.mjs --product-preview` — expands `@include` partials,
   injects the SEO head, asset manifest and category/brand directory, swaps
   `@vite(...)` for `/preview.css` + `/preview-app.js`, and writes one
   `index.html` per route into `dist/`.
3. Static assets (`public/assets`, `resources/js`) are copied into `dist/`.

The existing Node preview server (`scripts/preview.mjs`) is untouched and still
runs the same rendering pipeline locally — the two outputs stay consistent.

## Configuration (`vercel.json`)

| Setting | Value |
|---|---|
| Build Command | `npm run build:vercel` |
| Output Directory | `dist` |
| Framework Preset | Other |
| Install Command | `npm install` (default) |
| Node.js Version | 22.x |

`vercel.json` also declares:

- `cleanUrls: true` / `trailingSlash: false` — `/katalog` serves
  `dist/katalog/index.html` directly, no `.html` suffixes, no trailing slash.
- Redirects `/login` → `/masuk` and `/register` → `/daftar` (mirrors the Laravel
  redirect routes).
- Cache headers for `/assets/*`, `/preview/*`, `/preview.css`, `/preview-app.js`.
- `X-Content-Type-Options: nosniff` on all responses.

Any unknown URL falls back to `dist/404.html` (Vercel's built-in 404 handling
picks the file up automatically).

## Routes prerendered

`/`, `/kategori`, `/brand`, `/tentang`, `/kegiatan`,
`/kegiatan/sunday-5k-run`, `/katalog`, `/keranjang`, `/cabang`, `/masuk`,
`/daftar`, `/checkout`, `404.html`, `robots.txt`, `sitemap.xml`.

With `--product-preview` the four Figma demonstration products are also
prerendered: `/produk/preview-morelia-neo-iv-beta`, `/produk/preview-kanky-zen`,
`/produk/preview-kanky-story-kogyuku`, `/produk/preview-spark-fb-ball`.

## Frontend-only preview behaviour

Because there is no backend, the client preview enables the existing
**temporary** product catalog preview module
(`resources/js/preview/product-catalog/`) through the
`data-product-catalog-preview="true"` attribute on `<html>`. That module:

- ships 4 Figma sample products so the catalog, product detail, cart and
  checkout look complete;
- stores the demonstration cart in `localStorage` under an isolated namespace
  (`planet_shoes_preview_*`) — nothing touches real order data;
- simulates checkout up to a "Pembayaran diterima (SIMULASI BERHASIL)" screen.

Nothing here talks to a database, creates a real order, or processes a real
payment. The plain build (`npm run build:vercel:plain`) leaves the preview
module out entirely.

## Local verification

```bash
npm install
npm run build:vercel     # builds dist/
npm run test:vercel      # asserts every route prerenders cleanly
npm run preview          # same rendering, served over HTTP without the preview data
npm run preview:client   # same rendering served over HTTP with the preview data
```

## Importing into Vercel

1. Push the branch, open Vercel → **Add New… → Project**.
2. Import `flexbox-studiocode/planet_shoes_purwokerto`, select the branch.
3. **Framework Preset:** `Other`.
4. **Build Command:** `npm run build:vercel` (picked up from `vercel.json`).
5. **Output Directory:** `dist` (picked up from `vercel.json`).
6. Leave **Install Command** and **Node.js Version** at their defaults.
7. Deploy. The public preview URL is ready — no environment variables needed.

## Notes

- `robots.txt` disallows crawling and `sitemap.xml` is empty, because this is a
  client preview, not the production domain. Both are produced by
  `scripts/seo.mjs` using the same `indexable: false` path the local preview uses.
- The production Laravel app is unaffected: `npm run build` still runs the
  Vite build only, `php artisan` routes, models and tests are untouched.
- `dist/` and `.vercel/` are git-ignored; they are build output.
