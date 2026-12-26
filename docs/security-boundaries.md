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
