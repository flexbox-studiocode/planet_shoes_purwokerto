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
