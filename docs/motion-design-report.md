# Planet Shoes Purwokerto — Comprehensive Motion Design & Micro-Interaction Report

- **Project:** Planet Shoes Purwokerto (`planet_shoes_purwokerto`)
- **Working Branch:** `feat/frontend-motion-and-micro-interactions` (branched from `origin/main` at `a3b80f3`)
- **Scope:** Strictly frontend-only (`resources/css/*.css`, `resources/js/*.js`, `tests/Frontend/motion.test.mjs`, `docs/motion-design-report.md`)
- **Verdict:** **CONDITIONAL PASS** — All 52 frontend unit tests, HTTP smoke check, production Vite build (`vite v7.3.8`), and live Chrome (`159.0.8154.59`) + Edge (`159.0.4402.55`) real-pointer stress, reduced-motion, and responsive checks (`10` viewports × `11` routes = `110` combinations per browser) passed with `0` regressions; Firefox/WebKit and live Laravel+MySQL `/checkout` and `/pesanan/{token}` runtime submissions remain unverified locally.

---

## 1. Executive Summary

A full motion design, micro-interaction, accessibility, and performance audit was conducted against the `origin/main` baseline (`a3b80f3`) on `http://127.0.0.1:4173` and cross-referenced with Figma (`WRIPRKhhZwSr1NxxEvVTCR`).

- **Routes Audited (Preview):** `/`, `/katalog`, `/kategori`, `/brand`, `/kegiatan`, `/kegiatan/sunday-5k-run`, `/tentang`, `/cabang`, `/keranjang`, `/masuk`, `/daftar`.
- **Static Design & Copy Preservation:** `0` Blade templates, `0` backend files, and `0` copy strings were altered. Header (`83px`) and canonical footer (`570px` on `/`, `/kegiatan`, `/keranjang`) geometry remained unchanged.
- **Key Motion Defects Resolved:**
  1. **LCP Hero Opacity Animation Removed (`motion.js`):** Removed the `500ms` Web Animation on `.hero-art img` on initial load, preventing above-the-fold opacity flicker and reducing throttled CLS (`0.0612` → `0.0108`).
  2. **Above-the-Fold Scroll Reveal Guarded (`motion.js`):** Elements already visible inside the initial viewport (`top < innerHeight * 0.92`) are skipped by `IntersectionObserver` instead of flashing `opacity: 0.35 → 1` on load.
  3. **Button Transition Clobber & Disabled `:active` Fixed (`home.css`, `interactions.css`):** Removed duplicate `.button` / `.icon-button` transition declarations in `interactions.css` that stripped `transform` transitions, and scoped `:active` scale (`0.97`) and brightness to `:not(:disabled)`. Verified `.event-register[disabled]` has `transform: none` under pointer press (baseline was `matrix(0.97, 0, 0, 0.97, 0, 0)`).
  4. **Brand Tile Double Lift & Hitbox Shift Removed (`home.css`, `pages.css`, `interactions.css`):** Removed `.brand-tile:hover` `transform` + `opacity: .65` conflicts so only the inner logo/name lifts smoothly (`-2px`) while the link hitbox stays stationary.
  5. **Overlay Mutual Exclusion & Non-Interactive Toast (`storefront.css`, `storefront.js`, `navigation.js`, `branch.js`):** Wired `navigation:panel-opened` and `navigation:close-panels` so hover-opening or keyboard-opening a dropdown closes `#header-search` (and vice versa), added `closeHeaderOverlays()` inside `openDialog()`, set `pointer-events: none` on `.toast` and `dialog:not([open])`, and added `pageshow` bfcache cleanup.
  6. **Unified Motion System & Reduced Motion (`storefront.css` + all CSS/JS modules):** Added CSS custom properties on `:root`, eliminated `transition: all`, standardized durations/easings, and ensured `prefers-reduced-motion: reduce` stops non-essential movement while preserving color, border, focus, and interaction state.

---

## 2. Motion Audit Inventory (Key Findings & Fixes)

| ID | Priority | Component / Route | Trigger | Before Behavior | Corrected Behavior | Status |
|---|---|---|---|---|---|---|
| `MOT-01` | P0 | Hero Art (`motion.js`) | Page load | `.hero-art img` animated `opacity: 0.6 → 1` (`500ms`) | Removed load animation on LCP hero image | Fixed |
| `MOT-02` | P1 | Scroll Reveal (`motion.js`) | Initial load / scroll | Above-fold items flashed `opacity: 0.35 → 1`; no `document.hidden` or full listener cleanup | Skip `top < innerHeight * 0.92`; `300ms` enter ease; full cleanup on `pagehide` & `visibilitychange` | Fixed |
| `MOT-03` | P1 | Disabled Buttons (`home.css`, `interactions.css`) | Pointer `:active` | `.event-register[disabled]` scaled to `0.97` on press | Scoped `:active:not(:disabled)` on `.button`, `.icon-button`, `.assistant-panel button` | Fixed |
| `MOT-04` | P1 | Header Overlays (`navigation.js`, `storefront.js`) | Hover/key open vs Search | Hover-opening `#nav-brands` while `#header-search` was open overlapped both panels | Mutual exclusion via `navigation:panel-opened` and `navigation:close-panels`; `openDialog()` closes header overlays | Fixed |
| `MOT-05` | P1 | Toast & Closed Dialogs (`storefront.css`) | Overlay / dismissal | `.toast` defaulted to `pointer-events: auto`; closed dialogs had no explicit guard | `.toast` and `dialog:not([open])` enforce `pointer-events: none` | Fixed |
| `MOT-06` | P2 | Brand Tiles (`home.css`, `pages.css`, `interactions.css`) | Hover | Double `-3px` lift (tile + child) and `opacity: .65` flash | Stationary `.brand-tile` hitbox; inner logo/label lifts `-2px` on fine pointer | Fixed |
| `MOT-07` | P2 | Buttons & Icon Controls (`home.css`, `interactions.css`) | Hover / `:active` | `interactions.css` overwrote `home.css` `.button` transition, dropping `transform` | Unified token-based property transitions on `.button` and `.icon-button` | Fixed |
| `MOT-08` | P2 | Hero Carousel (`home-interactions.js`) | Arrow / Swipe / Key | `600ms` slide duration; reduced-motion listener omitted `slide.inert` sync and `pagehide` cleanup | `400ms` `--ease-standard`, `inert` sync on media change, `pagehide` reset | Fixed |
| `MOT-09` | P2 | Dropdowns & Megamenus (`navigation.css`, `interactions.css`) | Open / Switch | Conflicting `menu-open` (`5px` down) vs `nav-enter` (`-5px` up) | Unified `nav-enter` (`220ms` `--ease-enter`), chevron `220ms`, arrow micro-shift `160ms` | Fixed |
| `MOT-10` | P2 | Instagram Gallery (`interactions.css`) | Hover / Focus / Tap | Fine-pointer hover + focus-visible grayscale-to-color (`250ms ease`), no `:active` tap feedback | Preserved `250ms ease` color + `#ffea00` outline; added `:active` single-tap reveal | Fixed |
| `MOT-11` | P2 | Branch Dialog & Cards (`interactions.css`, `branch.js`) | Open / Select / bfcache | Missing `pageshow` modal lock sync; CTA arrow static | Added `pageshow` sync, arrow `translateX(3px)` hover, `0.985` press feedback | Fixed |
| `MOT-12` | P3 | Forms, Catalog, Cart, Footer (`storefront.css`, `pages.css`, `account.css`, `editorial.css`, `categories.css`, `language.css`) | Focus / Hover / Checked | Abrupt input focus, size pills, shipping cards, and footer link states | Tokenized color, border, and background transitions (`160ms–220ms`) | Fixed |

---

## 3. Motion System Tokens (`resources/css/storefront.css`)

Defined on `:root`:
- **Durations:** `--motion-instant: 0ms`, `--motion-fast: 120ms`, `--motion-micro: 160ms`, `--motion-standard: 220ms`, `--motion-moderate: 300ms`, `--motion-emphasis: 400ms`.
- **Easings:** `--ease-standard: cubic-bezier(0.4, 0, 0.2, 1)`, `--ease-enter: cubic-bezier(0, 0, 0.2, 1)`, `--ease-exit: cubic-bezier(0.4, 0, 1, 1)`.
- **Rules:** Zero `transition: all` across all stylesheets; compositor-friendly `transform` and `opacity` for spatial motion; `@media (hover: hover) and (pointer: fine)` guards hover lifts; `@media (prefers-reduced-motion: reduce)` collapses transitions/animations to `0.01ms` and sets `scroll-behavior: auto` while retaining color, border, background, and `:focus-visible` states.

---

## 4. Verification & Testing Evidence

### 4.1 Automated Tests & Production Build
- `npm test` (`tests/Frontend/*.test.mjs`): **52/52 passing** (`0` failed, `0` skipped), including 6 new tests in `tests/Frontend/motion.test.mjs`.
- `npm run test:smoke` (`tests/Smoke/preview-http.mjs`): **1/1 passing**.
- `npm run build` (`vite v7.3.8`): Succeeded in `1.64s` — `app-BL6VQNO-.css` (`120.38 kB`, gzip `22.87 kB`), `app-x0UY1cq5.js` (`42.37 kB`, gzip `14.09 kB`), zero build errors.

### 4.2 Responsive & Cross-Browser Matrix (Real Chrome 159 & Edge 159 via CDP)
- **Viewports Tested (10 widths):** `320px, 360px, 390px, 430px, 768px, 1024px, 1280px, 1440px, 1920px, 2560px`
- **Routes Tested (11 routes):** `/`, `/katalog`, `/kategori`, `/brand`, `/cabang`, `/kegiatan`, `/tentang`, `/keranjang`, `/masuk`, `/daftar`, `/kegiatan/sunday-5k-run`
- **Results:** `110` route-viewport combinations in **Chrome 159** and `110` in **Edge 159**:
  - Horizontal overflow: `0`
  - Header overflow: `0`
  - Runtime/console exceptions: `0`
  - Failed network requests: `0`

### 4.3 Interaction, Stress, Accessibility & Reduced-Motion Checks (Chrome 159 & Edge 159)
- **Hero Rapid Clicks (10× alternating Next/Prev):** `1` visible slide, `0` stuck `.is-leaving`, `0` `inert` leaks.
- **Hero Touch Swipe (`390×844`):** Swiping right-to-left transitioned cleanly to `"2 dari 2: Koleksi sepatu hitam"`.
- **Instagram 12-Tile Hover Sweep & Leave:** `12/12` `elementFromPoint` hit-tests matched the expected `.social-tile` (`href="https://www.instagram.com/planetshoespwt.id/"`), `maxConcurrentHover: 1`, and mouse leave restored `grayscale(1) brightness(0.58)` across all 12 tiles.
- **Overlay Mutual Exclusion:** Clicking `#open-search` closed `#nav-brands`; hovering `[data-nav-toggle="nav-brands"]` closed `#header-search`; clicking `[data-nav-toggle="nav-categories"]` closed `#header-search`; Escape closed all panels (`allHidden: true`).
- **Modal Stress & First-Visit Persistence:** Rapid open → Escape mid-entrance → reopen → backdrop click closed `#branch-dialog`, cleared `has-modal-open`, and allowed immediate `elementFromPoint` hit on underneath hero link. Fresh profile confirmed auto-open on first visit, persistence to `localStorage` (`purwokerto`), toast feedback, and no reopen after reload. Mobile `390×844` branch dismissal restored focus to `.navigation > summary`.
- **Disabled Control Check (`/kegiatan/sunday-5k-run`):** `.event-register[disabled]` reported `transform: none` during pointer press.
- **Reduced Motion (`prefers-reduced-motion: reduce`):** `scrollBehavior: "auto"`, `0` running Web Animations during hero switch, `inertCorrect: true`, instant Instagram hover color (`grayscale(0) brightness(1)`), and clean modal open/Escape dismissal.
- **Resize (`390px → 1280px`) & History (`history.back()` / `history.forward()`):** Zero overflow and zero stale modal scroll locks.

### 4.4 Laboratory Performance Comparison (Chrome 159 on `/`, `1440×900`)

> Note: These are **laboratory measurements** from headless Chrome CDP against the local Node preview server, not Real-User Monitoring (RUM) field metrics such as field INP.

| Metric | Baseline (Chrome) | After (Chrome) | After (Edge) | Target |
|---|---|---|---|---|
| FCP (Unthrottled) | `384ms` | `296ms` | `336ms` | — |
| LCP (Unthrottled) | `648ms` | `852ms` | `656ms` | `<= 2500ms` |
| CLS (Unthrottled) | `0.0225` | `0.0135` | `0.0126` | `<= 0.1` |
| LCP (4× CPU + Slow 3G, warm cache) | `2560ms` | `2472ms` | `1904ms` | `<= 2500ms` |
| CLS (4× CPU + Slow 3G) | `0.0612` | `0.0108` | `0.0152` | `<= 0.1` |
| CSS Transferred (`/preview.css`) | `23,698 B` | `24,704 B` | `24,704 B` | — |
| JS Transferred | `25,444 B` | `25,976 B` | `25,976 B` | — |
| Chrome Trace (Hero + Scroll + IG Hover) | — | `12` layouts (`2.93ms` max), `58` paints | — | — |

---

## 5. Remaining Limitations & Environment Constraints

- **Firefox & WebKit/Safari:** Mozilla Firefox is not installed on this Windows host, and the `playwright` Node package is absent (`node_modules` only installs dev dependencies from `package-lock.json` without `playwright`). Cross-browser testing covered **Google Chrome 159** and **Microsoft Edge 159**.
- **Laravel Server-Rendered Order/Checkout Runtime:** PHP/MySQL checkout submission (`/checkout`, `/pesanan/{access_token}`) was verified via CSS/template inspection and unit checks; live backend POST/database execution was outside the strictly frontend-only scope and requires PHP 8.4 + MySQL 8.4.
