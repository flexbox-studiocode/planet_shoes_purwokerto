# Deployment guide

Staging deployment only; this guide does not authorize production deployment.

1. Configure a persistent queue backend (`QUEUE_CONNECTION=database` or `redis`) and `BACKUP_USE_QUEUE=true`; do not leave the target production queue as `sync`.
2. Ensure queue and failed-job migrations have run. Start a supervised, restartable worker consuming `backups,default`, with timeout `3600`; set the backend `retry_after` above the timeout (staging default: `3720`).
3. Use persistent private storage with sufficient temporary and archive capacity. Confirm PHP, reverse proxy, container memory/CPU, and disk limits accommodate expected archives.
4. Deploy the application migration and frontend assets in staging. Verify worker health and run a small export followed by a representative anonymized export; check ZIP checksum, restore preview, progress, and failed-job handling.
5. Record stage metrics and compare against a baseline on the same host before accepting performance improvement.

The workspace cannot confirm the actual Coolify environment or that a deployed worker is running.
