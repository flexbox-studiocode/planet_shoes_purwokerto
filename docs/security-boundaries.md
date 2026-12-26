# Security review of a14b64a

Local PHP 8.4.15, MySQL 8.4.3 on loopback with a new empty schema, array sessions, fake queue and synthetic data. No external payment. OWASP Top 10 A01/A07 and ASVS access control, identity and session requirements guide this review. Severity reflects impact and prerequisites.

## Pre-change evidence

Temporary SecurityBoundaryTest against the base returned 3 failures in 3 tests, 10 assertions. These are sanitized observations.

- High, guest confidentiality, POST /chatbot/message and GET /asisten-ai. After session invalidation a fresh guest with the same network and browser attributes still saw the synthetic marker. ChatbotController::resolveSessionId derived ownership from shared attributes. Use a random session-bound identifier, rotate on reset and prevent storage of the history response in shared caches.
- High, account recovery, POST /akun/verifikasi/ganti-email. A verified test account changed from qa@example.test to new@example.test via the registration correction handler. It checked login only and retained verification. A borrowed session could redirect password recovery. Restrict correction to pending registrations and serialize changes with OTP issuance and verification.
- High, customer identity, PUT /akun/profil. After saving a different email, hasVerifiedEmail() returned true before any new OTP. The profile update retained the previous timestamp and allowed a recovery address change without reauthentication. Require the current password for changes, clear verification, replace the challenge atomically and gate protected features pending verification.
