# Brand navigation and seller product workflow

## Storefront Brand menu

The menu now lists brands as links directly to their collection. Search supports
case differences and surrounding spaces, has a clear action, and explains an
empty result. All 49 canonical brands remain available. Keyboard arrow navigation
and native link activation are supported. The former brand/category preview step
has been removed from this menu.

## Admin products

- Product overview with total, published, draft and out-of-stock summaries.
- Status tabs, name/SKU search, category, brand and inventory filters; name/newest
  sorting and 20/50/100 results per page.
- Product creation includes up to nine photos, color/size combinations, bulk price
  and initial quantity entry, optional automatically generated SKUs, and draft saving.
- Initial product, variants, inventory movements and image records are saved in
  one transaction. Uploaded files are cleaned up if that transaction fails.
- The edit form supports inline price and quantity updates. Unchanged inputs are
  omitted. Inventory edits retain the inventory permission check and audit trail;
  a stale quantity snapshot prevents overwriting intervening stock changes.
- Existing per-variant editors, inventory history, archive confirmations and
  resource permissions remain available.

The sectioned form and variation matrix use the seller workflow described in the
[Shopee seller product guide](https://cdngarenanow-a.akamaihd.net/shopee/seller/seller_cms/c2ffc8eee12b77f0fb822a5775cc6841/Panduan%20Daftar%20Produk%20Shopee%20Mall.pdf).
The implementation uses Planet Shoes' existing catalog and inventory model.

## Planet Shoes layout and palette update

The nine screenshots supplied in the WhatsApp ZIP guide the layout: a photo-card
catalog with an optional table view, section navigation above the editor, and a
live product preview beside it. Product names, prices, variant counts and selected
photos update in the preview as the form is filled.

The admin product accent uses Planet Shoes yellow (`#ffea00`) with dark text.
Buttons, hover states, active tabs, step markers, stock highlights and upload
areas use the same yellow/neutral palette. The previous orange accents have been
removed. Existing catalog, archive, inventory and permission behavior is retained.

### Follow-up desktop/mobile QA

The grid, table, create and edit pages were checked at 320, 390, 768, 1024 and
1440px (20 page/viewport combinations). No page-level horizontal overflow or
orange UI accents were observed. Primary-button and archive-dialog hover states
also use yellow backgrounds and dark text; the archive dialog was cancelled.

Three layout defects were corrected:

- Kartu/Tabel controls wrapped inside words at 320px. They now retain their width
  and single-line labels.
- Card action text exceeded its 60px container by 3px on the smallest layout. A
  short visible label now fits, with a full product-specific accessible label.
- On a 720px-high desktop viewport, the publication panel extended to about
  705px behind a save bar beginning around 644px. The sidebar now scrolls within
  the available height; its lower edge stays above the save bar. On mobile it
  returns to normal document flow.

Scrollable product/variant tables and the sidebar now have accessible names and
keyboard focus. Card focus outlines render inside the clipped card boundary.

The bulk action label also inherited the final status-tab label through Blade
include scope, showing “Diarsipkan” before an action was taken. The component now
uses a dedicated `bulkActionLabel` parameter. Its default archive instruction and
the featured-products removal override are preserved; a response regression
assertion checks the product action label.

## Verification

- 195 frontend tests, including matrix deduplication, bounds and preservation of
  existing values.
- 42 focused backend tests covering product creation, images,
  CRUD, archives, access boundaries, transaction rollback, drafts, inline updates
  and stale inventory rejection.
- Production build and HTTP smoke test passed.
- Browser checks: Brand search, empty/clear states and direct collection link;
  four variations created and saved together; product edited; multiple photos
  previewed, removed and uploaded; inline price/stock update; empty-variation
  draft saved; responsive product list and edit form.
- Browser admin checks used a separate local SQLite fixture database and synthetic
  products, not the store database.

The full backend suite was also attempted with SQLite. It stopped at
`CheckoutFlowTest::test_checkout_recalculates_totals_server_side_and_clears_cart`
on its SQL cart-lock assertion (184 tests executed). Full-suite parity must be
checked with the project's MySQL environment; the focused admin suite above passed.
