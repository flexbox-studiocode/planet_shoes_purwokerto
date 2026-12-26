# Security review of a14b64a

Local PHP 8.4.15, MySQL 8.4.3 on loopback with a new empty schema, array sessions, fake queue and synthetic data. No external payment. OWASP Top 10 A01/A07 and ASVS access control, identity and session requirements guide this review. Severity reflects impact and prerequisites.

## Pre-change evidence

Temporary SecurityBoundaryTest against the base returned 3 failures in 3 tests, 10 assertions. These are sanitized observations.

- High, guest confidentiality, POST /chatbot/message and GET /asisten-ai. After session invalidation a fresh guest with the same network and browser attributes still saw the synthetic marker. ChatbotController::resolveSessionId derived ownership from shared attributes. Use a random session-bound identifier, rotate on reset and prevent storage of the history response in shared caches.
- High, account recovery, POST /akun/verifikasi/ganti-email. A verified test account changed from qa@example.test to new@example.test via the registration correction handler. It checked login only and retained verification. A borrowed session could redirect password recovery. Restrict correction to pending registrations and serialize changes with OTP issuance and verification.
- High, customer identity, PUT /akun/profil. After saving a different email, hasVerifiedEmail() returned true before any new OTP. The profile update retained the previous timestamp and allowed a recovery address change without reauthentication. Require the current password for changes, clear verification, replace the challenge atomically and gate protected features pending verification.
## Resolution and sanitized evidence

All three locally reproduced High findings are fixed. The same temporary probes went from 3 failures in 3 tests (10 assertions) to 3 passing tests (12 assertions). Permanent regression cases are in tests/Feature/SecurityBoundaryTest.php.

| Boundary | Before | After |
| --- | --- | --- |
| Guest chat | A new session saw the previous synthetic marker | Random session key, private no-store history, original session retains history and fresh session excludes marker |
| Registration correction | Verified customer could change recovery address | HTTP 403 and original address retained |
| Profile | New address inherited verification | Missing password rejected, valid password clears verification and protected profile redirects to OTP |

Customer changes use a locked row and transaction for address and OTP replacement. Resend checks the current address under lock. A password field is required only for changing the email. Existing saved conversations and customer records were not migrated. Legacy guest histories keyed only by network attributes are intentionally unreachable from new sessions.

## Local verification

PHP 8.4.15 with GD, isolated MySQL 8.4.3, synthetic records, simulated payments. PHPUnit passed 325 tests and 543771 assertions. Node passed 179 tests with zero skipped. npm audit reported zero findings and Composer audit --locked reported zero advisories. Composer emitted an outdated CLI warning. Git diff whitespace check passed.

OWASP Top 10 and ASVS guided review of identity, sessions, access control, validation, business logic, configuration and data protection. Executed coverage includes storefront and admin rendering, customer ownership and admin permissions, CSRF handling, password and OTP flows, API throttling, image uploads, inventory, checkout, vouchers, payment amount and provider checks, shipping webhook authentication and replay, AI endpoint validation, CSV handling and response headers. Reviewed route guards, query bindings, environment examples and staging guidance. Limited tracked-file and credential pattern checks found no matches.

No outstanding High or Critical finding among the reproduced cases. Coverage is partial. No live payments, production access, browser layout comparison, concurrency stress, exhaustive XSS/SQL injection or SSRF testing, full secret history scan, deployed CORS, proxy, cookie, database privilege or provider configuration verification. Review prior email changes and guest history access in an authorized environment. Validate the queue worker and OTP delivery in staging before release. See docs/security-boundaries.md for the baseline and scope.

## Follow-up on 646ed37

Local regression probes, PHP 8.4 and a newly initialized disposable MySQL schema on loopback. No provider traffic in the HTTP client probe. OWASP ASVS categories include encoding, validation, external communication and business logic. These are control observations, not proof of exploitation.

| Control and location | Before implementation, 8 tests / 40 assertions / 3 failures | Intended change |
| --- | --- | --- |
| Chat output, ai-chat Blade | Pass. Synthetic size label, ampersand and quotes escaped in HTML. | Keep escaped interpolation and add regression coverage. |
| Catalog search, HomeController | Pass. A synthetic name containing punctuation was a bound LIKE value and absent from SQL text. | Keep query builder and retain binding test. |
| Medium, AI HTTP clients | Fake OpenAI-compatible connection saw redirect options enabled. Redirects can change the destination after validation. | Disable automatic redirects for model lists, checks and completions. |
| Medium, checkout | Existing checkout completed with server totals. SQL listener observed no explicit cart item write lock. The quote check preceded the cart lock. A concurrent edit could leave a quote inconsistent with the purchase. | Acquire cart and item locks before checking the cached quote and reading totals. |
| Medium, email correction | Two model snapshots loaded before the first change. The service accepted the outdated second save, replacing the first address. | Check the original email under the customer lock and serialize resend cooldown checks. |

The checkout observation concerns lock coverage. Duplicate orders were not demonstrated. The email test uses deterministic stale reads, not parallel HTTP requests.

### Retest and parallel smoke evidence

The original focused command selected SecurityBoundaryTest, stale_customer_snapshot, checkout_recalculates_totals_server_side and ssrf_endpoint_validator. Baseline ecba5dd failed 3 of 8. After the service changes all 8 passed with 50 assertions. The final suite expanded the HTTP check to five clients and checked stale resend behavior.

- Chat HTML and catalog binding stayed green. The synthetic marker was encoded and the catalog search value stayed out of SQL text.
- All five AI connection checks used fake HTTP with automatic redirects disabled. Reviewed all 15 client call sites. Endpoints should point at the final HTTPS URL. No live DNS, proxy, rebinding, or network egress test.
- Checkout now locks cart and item rows before validating the cached shipping quote and calculating server totals. The listener saw the cart item lock. The existing test still checks one order, quantity, subtotal and cart cleanup.
- The second stale email write failed validation. The first address and OTP hash persisted. A later resend with a stale snapshot queued no additional mail. The resend cooldown check now runs under customer and verification locks.

Two-process smoke on the patched services used synthetic committed fixtures outside the PHPUnit rollback transaction. Two independent PHP workers with separate MySQL connections synchronized on a local file barrier before acquiring the cart lock for the same one-line cart, each with mock shipping. One order committed, one domain rejection, one persisted order and zero remaining cart items. Two workers loaded the same pending customer before a barrier and requested distinct addresses with a fake queue. One change committed, one validation rejection, one persisted verification challenge. Both barriers recorded two arrivals. One pair per scenario, without a pre-change parallel run. This covers service transactions, not multiple web nodes, prolonged load, competing voucher redemptions or simultaneous provider callbacks.

Final local runs passed 328 PHPUnit tests with 543792 assertions and 179 frontend tests with zero skipped. The disposable server was stopped. No live payment or production database was used. These results supersede the earlier local counts for the follow-up. XSS and SQL binding checks cover only the named render and query paths.

## Follow-up on 75ea9a0

Local MySQL on loopback, synthetic records and Laravel HTTP fakes. Before changing HTTP dispatch, SecurityBoundaryTest ran 8 tests, 57 assertions and 1 failure. The DNS adapter was present for injection but the original clients did not consult it.

- Medium, outbound AI clients, OWASP A10. A connection check using a reserved test hostname and a simulated loopback answer returned true from a fake HTTP success response. The control expected false and zero dispatches. Existing checks cover URL syntax and redirects. A configured hostname resolving to a non-public destination could direct traffic outside the intended trust boundary. Validate all answers immediately before dispatch and pin the selected destination while keeping the TLS hostname. No actual internal resource was contacted.
- Encoding regression checks passed before changes for stored labels on product detail and the admin product table, the reflected admin filter attribute and guest chat text. The synthetic labels contained angle brackets, quotes and ampersands.
- SQL regression checks passed before changes for storefront catalog name, brand and category filters, admin product and order searches and invalid sort rejection. A synthetic apostrophe-containing label appeared as a bound parameter. The invalid sort returned HTTP 422.

These observations cover the named paths and HTML responses. They do not establish application-wide XSS or SQL injection coverage.

### Follow-up results

The regression tests and sanitized baseline precede the client change in Git. Run vendor/bin/phpunit --filter SecurityBoundaryTest in a disposable test environment only. The resolver simulation uses an in-process test double and fake HTTP responses. No DNS settings on the machine were changed.

| Control | After |
| --- | --- |
| Storefront and Admin output | Stored product labels were encoded on both pages, the filter attribute retained its encoded value, and the guest chat assertion passed. |
| Storefront and Admin SQL | Catalog search, category, brand, product and order filters retained bindings. Unknown sort rejected with 422. |
| AI outbound requests | Fixed locally. Five clients each rejected empty DNS, IPv4 loopback, IPv6 loopback and mixed public/private answers. All 20 checks stopped before HTTP dispatch. Public fixtures retained the HTTPS hostname, with the IPv6 address and custom port pinned in the captured cURL options. |

The common transport covers connection checks, model listing and completions across five providers. It validates the URL and all returned addresses, selects the first validated address per request, keeps redirects off and requests a fresh direct cURL connection. AI calls require PHP cURL and working A/AAAA resolution. Environments requiring a forward proxy should verify compatibility before rollout. The fake inspected transport options without a live TLS connection, resolver service or provider request.

### Repeated parallel checks

Ten new synthetic fixtures on a separate loopback MySQL instance. Each pair used two PHP processes, separate database connections and a local file barrier. Both workers arrived for every pair. Shipping was mocked, the queue was fake and unexpected HTTP was blocked.

| Scenario | Earlier PR run | Repeat on patched services |
| --- | --- | --- |
| Checkout, same cart, one item, barrier before cart lock | One pair, one committed order | 10 pairs, 10 commits and 10 domain rejections. Every fixture ended with one order and zero cart items. |
| Change pending email, two addresses, barrier after reading account | One pair, one committed change | 10 pairs, 10 commits and 10 validation rejections. Every fixture ended with one verification challenge. |

The repeat exercises the existing service transactions. No duplicate commit was observed. No checkout or email code change was needed for these cases. This is a local service smoke test, not an HTTP load test or a multi-node test. The local worker helper is outside the repository. Payment and production systems were not contacted. The MySQL instance was shut down.

### Final local checks

- SecurityBoundaryTest passed 9 tests and 83 assertions after expanding the DNS matrix.
- Full Laravel suite passed 332 tests and 543841 assertions.
- Frontend suite passed 179 tests, zero failures and zero skips.
- Remaining coverage includes browser DOM execution, other query and HTML contexts, actual staging DNS and TLS behavior, and sustained contention. No new Critical or High issue was confirmed by these checks.
