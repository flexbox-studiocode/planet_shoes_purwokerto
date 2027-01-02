# Backup architecture

- Export requests calculate an authorized preview. Jobs are dispatched to the configured `backups` queue when the default queue connection is non-synchronous. Synchronous execution is limited by the configured estimated archive size; oversized exports fail with an actionable message instead of occupying the web request.
- `RunBackupExportJob` allows two attempts and a 3600-second timeout. Database queue `retry_after` must remain longer than the job timeout. Staging compose runs a restartable worker for `backups,default`.
- Media remains streamed from storage into `ZipArchive::addFile()`, deduplicated by archive entry, content-validated, checksummed, and separated between public and private paths. Already-compressed media uses ZIP store mode.
- JSON is written to temporary files in chunks and added to ZIP from file paths. Checksums, manifest, metadata, media manifest, and existing archive format remain in place.
- Live progress is persisted on the backup record, not simulated in the browser. Per-job runtime metrics are stored with the final report.

Known limits: module queries and payload mappings still materialize collections in memory; no production worker lifecycle or storage performance was verified. Configure a persistent database/Redis queue and supervised worker in the target environment before accepting large exports.
