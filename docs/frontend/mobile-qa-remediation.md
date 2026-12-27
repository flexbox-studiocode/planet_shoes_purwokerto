# Mobile storefront QA and fixes

QA was performed against the local frontend preview, on top of commit `5420723`.

## Fixed defects

1. **Homepage content jumped when the carousel changed slides.** The collection
   and store banners used different heights. At 390px, the carousel changed from
   390px to about 322px, moving the product section by about 68px. The carousel now
   reserves a bounded height and every slide fills it. The store artwork uses
   `contain` so its text remains visible. At 320px, both slides measured 390px and
   the product section retained the same document offset (about 737px).
2. **The compact homepage banner button overlapped the artwork at 320px.** The
   alternate layout's percentage rows and larger heading left insufficient room
   for its copy. It now uses the same copy area and typography as the main mobile
   banner. After retesting, the button ended about 10px above the artwork.
3. **Reloading a restarted local preview could retain old CSS and JavaScript.**
   Unversioned preview code previously allowed one hour of browser caching. CSS,
   the preview entry point, and source modules now return `Cache-Control:
   no-store`. Static images and fonts retain their existing cache policies.
   HTTP regression coverage checks the relevant responses.

## Validation

- `npm test`: 187 passed.
- `npm run test:smoke`: passed, including the preview cache regression assertions.
- `npm run build`: passed.
- `git diff --check`: passed.
- Browser checks at 320px and 390px: homepage carousel, compact homepage, menu,
  category navigation, English translations, short-screen filter scrolling,
  filter close action and focus return, empty cart, and login layout.
- Desktop check at 1440px: brand page and navigation.
- No page-level horizontal overflow in the inspected mobile states; no console
  errors observed on the inspected cart and brand pages.
- Reloading the same preview origin after a restart picked up the compact-layout
  correction without changing ports or clearing browser storage.

## Coverage limits

The preview contains no database-backed inventory. Real product purchase,
customer authentication, payment, shipping, and order persistence were not
verified end to end. PHPUnit could not start because this checkout does not have
`vendor/autoload.php`; this is an environment limitation, not a passing backend
test result. No deployment or live transactions were performed.

Local artwork under `public/assets/minets/` and
`public/assets/planet-shoes-ai-mascot-pluto.png` is outside the scope of this change.
