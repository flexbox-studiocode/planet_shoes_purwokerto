# Baseline audit

The implementation was based on `origin/main` at `a0966a7` (PR #159). Existing backup, audit, branch-scoping, and CMS workflows were inspected before changes. The workspace already contained an unrelated `package-lock.json` modification; it was left untouched.

Findings addressed in this branch:

- Backup queueing was enabled by default in backup configuration, but `.env.example` still selects `QUEUE_CONNECTION=sync`; large synchronous exports are now rejected above the configured 50 MiB estimate.
- The staging compose worker now consumes `backups,default`, uses a 3600-second timeout and is restartable. Database `retry_after` is 3720 seconds.
- ZIP media files are stored without redundant recompression; JSON staging is file-backed and the summary size estimator no longer performs a checksum pass for every media file.
- Queue progress and per-stage export measurements are persisted and visible in backup detail.
- A Super Admin-only navigation/control-center entry point was added.

Not verified: production/Coolify environment variables, live worker health, production database or storage. No production system was accessed.

The exporter still builds per-module Eloquent collections and payload arrays before JSON encoding. Large-data chunking is not complete; the measurements added here are intended to expose that cost before further optimization.
