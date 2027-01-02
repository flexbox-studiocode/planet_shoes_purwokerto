# Regression QA report

## Verified

- Targeted PHPUnit tests for a real database-queue export and Super Admin Control Center passed: **3 tests, 37 assertions**.
- The queue test posts an export request, verifies a pending record in the `backups` queue, runs Laravel's worker once, then verifies a completed backup archive and consumed queue row.
- The complete backup/restore feature file passed: **16 tests, 123 assertions**.
- Frontend tests passed: **251 tests**. Vite production build completed.
- Pint and `git diff --check` passed.

## Full-suite result

- Full PHPUnit suite: **721 tests, 546,599 assertions, 5 failures**. Failures observed in `AdminSystemTest::test_voucher_and_banner_use_existing_storage_and_validation`, `HomeTest::test_card_metrics_use_approved_reviews_and_real_variants`, `HomepageSoftDeletesRegressionTest::test_catalog_and_product_routes_stay_branch_consistent`, `ImportedProductPresentationTest::test_shopee_color_names_support_multiple_colors_and_custom_hex`, and `SeoTest::test_catalog_pagination_emits_self_canonical_and_prev_next_while_blocking_invalid_pages`. These areas are outside the behavior added here; this branch did not establish a fresh `origin/main` baseline run.

## Pending

- Staging worker restart/retry test, large anonymized archive benchmark, and 3-role cross-module destructive-action matrix.
- Performance-before/after comparison is unavailable without an anonymized representative snapshot; no speedup is claimed.

Do not treat this partial report as final production acceptance.
