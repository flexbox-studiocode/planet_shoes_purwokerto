# PR 80 staging verification

Status: blocked before HTTP. This run supplies no staging release approval.

## Revision and environment

- PR 80 was already merged at the start of this run. Its source branch is fix/customer-pages-responsive-audit at ee2ca53.
- The fetched main revision d8e792e contains the PR 80 merge 54e28b2 and the subsequent security changes from PR 79. The source branch at ee2ca53 lacks the shared AI transport and email and checkout hardening from PR 79. Verify a staging build containing both sets of changes before interpreting the results.
- The repository identifies https://test.planetshoes.id as the Coolify staging origin. The deployed revision could not be verified. No merge, deployment, provider traffic, payment, mail or customer mutation was initiated by this check.

## Staging evidence

The host resolved. Normal certificate verification remained enabled. No HTTP status was available for either /up or /katalog. Requests were restricted to the documented staging origin. No credentials, cookies or customer records were collected.

| Client | Observation |
| --- | --- |
| Chrome with Playwright | ERR_SSL_VERSION_OR_CIPHER_MISMATCH on both paths |
| Firefox with Playwright | SSL_ERROR_UNKNOWN on both paths |
| WebKit with Playwright | SSL connect error on both paths |
| Node HTTPS | TLS handshake failure on /up |
| Windows curl | Schannel handshake error on / |

The evidence locates the failure before the HTTP response. It does not identify the faulty component. No authenticated Coolify session or staging shell was available to inspect the domain mapping, certificate and application logs. A successful static preview would not establish the status of the Laravel deployment.

| Requested check | Staging result | Evidence still required |
| --- | --- | --- |
| Five AI clients | Blocked | Confirm the deployed revision, PHP cURL, staging DNS resolution, proxy policy and TLS results for each configured sandbox connection. Record only provider and outcome. |
| Browser rendering | Blocked | Confirm actual storefront and admin pages load and display synthetic product labels as text. Verify the dummy search value remains intact in the admin field. |
| Parallel checkout and email change, OTP delivery | Blocked | Confirm a staging-only database, mock payments, fake shipping and controlled test inbox. With synthetic accounts verify one order per cart, one accepted email change, delivery to the winning address and successful verification. Record counts only. |

## Supplementary local results

At ee2ca53, node --test tests/Frontend/responsive-qa.test.mjs passed 9 of 9 tests. The command node --test tests/Browser/responsive-qa.mjs passed 2 of 2 suites across Chrome, Firefox and WebKit in 45.1 seconds. These exercises use the local preview and synthetic layout fixtures. They do not cover staging HTML, outbound AI connectivity, concurrency over HTTP or OTP delivery. No application regression was confirmed by these local checks.

Resume with the correct staging URL and authorized access to the isolated staging service and controlled mail sink. Restore the HTTPS path first and record the deployed SHA. Keep production excluded.
