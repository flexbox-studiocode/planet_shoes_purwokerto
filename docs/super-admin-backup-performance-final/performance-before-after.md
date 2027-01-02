# Performance comparison

## What is measured

Completed exports now record module-export duration, ZIP finalization, archive checksum, media checksum duration/bytes, storage-copy duration, cumulative database query count/time, peak PHP memory, source media bytes, and total duration in `backups.report.performance`. The detail page exposes live backend progress and temporary archive size while an export is queued or running.

## Comparison status

No representative anonymized 33k-record / 12k-media dataset or baseline run is available in this workspace. The staging worker and production resources were not exercised. Therefore there are **no defensible before/after performance figures**, and this branch does not claim a measured speedup. The targeted database-queue feature tests verify that a real queued export is processed, but their small fixture is not a performance benchmark.

For a valid comparison, run the same anonymized database and media snapshot against the baseline and candidate builds on the same host, then record the `report.performance` fields, CPU and disk I/O, dataset shape, PHP memory limit, and worker/container limits. Do not compare test fixture timing with production timing.
