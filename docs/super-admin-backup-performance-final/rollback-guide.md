# Rollback guide

If staging backup jobs fail after deployment:

1. Stop submitting new exports and preserve queued/failed job rows and backup records for diagnosis.
2. Keep the queue backend and worker available until active jobs have stopped; do not delete pending jobs or temporary archives blindly.
3. Roll back the application release using the deployment platform's previous immutable release. Do not run destructive migrations or delete generated archives as part of rollback.
4. The added columns are nullable/defaulted and can remain during code rollback. Do not run the migration `down` while a release still reads those fields.
5. Re-enable export only after a worker processes a staging job and checksum validation succeeds.

Never restore or test rollback against production data without explicit approval and a verified backup.
