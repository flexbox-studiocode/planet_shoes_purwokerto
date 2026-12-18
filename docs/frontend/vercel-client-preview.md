# Vercel Frontend Static Deployment

Frontend-only static build of the Planet Shoes Purwokerto storefront for Vercel.
No PHP, no Laravel runtime, no MySQL, no API, and no temporary product preview data.

## How it works

The storefront views are Blade templates normally rendered by Laravel.
For static Vercel hosting without PHP, `scripts/prerender.mjs` reuses the same
"Blade-lite" renderer as `npm run preview` and outputs static HTML into `dist/`:

1. `node scripts/prerender.mjs` — expands `@include` partials, injects the SEO head,
   asset manifest, and category/brand directories, swaps `@vite(...)` for
   `/preview.css` + `/preview-app.js`, and writes one `index.html` per permanent route.
2. Permanent static assets (`public/assets`, `public/favicon.ico`, `resources/js`)
   are copied into `dist/`.

The temporary Figma product catalog preview, simulated cart, and simulated checkout
have been permanently removed (`PRODUCT_CATALOG_PREVIEW_ENABLED` and `--product-preview`
no longer exist). Product sections render the approved `"Katalog sedang disiapkan"`
empty state until the Laravel backend catalog is connected.

## Configuration (`vercel.json`)

| Setting | Value |
|---|---|
| Build Command | `npm run build:vercel` |
| Output Directory | `dist` |
| Framework Preset | Other |
| Install Command | `npm install` (default) |
| Node.js Version | 22.x |

`vercel.json` declares:

- `cleanUrls: true` / `trailingSlash: false` — `/katalog` serves
  `dist/katalog/index.html` directly without `.html` suffixes or trailing slash.
- Redirects `/login` → `/masuk` and `/register` → `/daftar`.
- Cache headers for `/assets/*`, `/preview.css`, `/preview-app.js`.
- `X-Content-Type-Options: nosniff` on all responses.

Any unknown URL (including removed `/produk/preview-*` or `/checkout` paths) falls
back to `dist/404.html`.

## Routes prerendered

`/`, `/kategori`, `/brand`, `/tentang`, `/kegiatan`,
`/kegiatan/sunday-5k-run`, `/katalog`, `/keranjang`, `/cabang`, `/masuk`,
`/daftar`, `404.html`, `robots.txt`, `sitemap.xml`.

## Local verification

```bash
npm install
npm test                 # runs frontend unit & integration readiness suite
npm run build:vercel     # builds static dist/
npm run test:vercel      # asserts every route prerenders cleanly with zero preview artifacts
npm run preview          # local HTTP storefront preview on http://127.0.0.1:4173
```

## Notes

- `robots.txt` disallows crawling and `sitemap.xml` is empty in static Vercel
  prerender output (`indexable: false`), preventing search indexing of the static host.
- The production Laravel app is unaffected: `npm run build` runs the Vite asset
  build (`public/build/`), and Laravel controllers, models, routes, and database
  migrations remain untouched.
- `dist/` and `.vercel/` are git-ignored build artifacts.
