# Changelog

All notable changes to Makhzan are documented here.

## Unreleased

### Docs
- Refreshed the package description (composer.json + GitHub) and the README (EN + AR) feature overview so the public face reflects everything through v0.6.0: routing rules, temporary URLs, integrity verification, lifecycle commands and replication.

## v0.6.0 - 2026-12-03

### Added
- Restore: `Makhzan::restore($file)` undoes a soft delete; it throws when every copy is already gone. Restoring a live file is a no-op.
- `makhzan:replicate <from> <to>`: copies every file on one space to another, SHA-256 verified, source untouched; existing copies are skipped and failures are listed per file (non-zero exit when any fail).

## v0.5.0 - 2026-12-03

### Added
- Temporary URLs: `Makhzan::temporaryUrl($file, $minutes)` returns a short-lived signed URL from the first live copy whose driver supports it (new `SupportsTemporaryUrls` contract, implemented by the Flysystem/S3-family driver). Drivers that cannot sign are skipped; a failed signing attempt falls through to the next copy; minutes are clamped to 1..10080.
- Garbage collection: `makhzan:gc` removes location rows on deleted spaces and reports files left with zero copies; `--check-remote` also drops locations whose copy is confirmed gone from its space (unreachable spaces are kept), `--purge` deletes the empty file records, `--dry-run` reports only. Backed by `GcService` and `Makhzan::gc()`.

## v0.4.0 - 2026-12-03

### Added
- Routing rules: steer files to a space by category and optional size range. Active rules are evaluated by ascending priority and add their spaces to the write candidates before the plain fill order; a rule with an optional per-rule mirror; broken rules (missing/full/failing space) fall through. `RuleService` with validated create/update/delete, `Makhzan::rules()`, and `Makhzan::store(..., $category)`.
- File deletion: `Makhzan::delete()` soft-deletes a file (copies stay), `Makhzan::forceDelete()` removes every copy from its space before deleting the record.
- `makhzan:prune` command: force-deletes files soft-deleted longer than `--days` (default 30), with `--dry-run`.

## v0.3.1 - 2026-12-03

### Added
- Factory coverage: every driver builds through `DriverFactory` without network calls.

## v0.3.0 - 2026-12-03

### Added
- `makhzan:verify` command: walks every recorded copy (optionally one space), checks it still exists on its space, refreshes `verified_at`, lists missing/unreachable copies and exits non-zero when any are found.

## v0.2.0 - 2026-12-03

### Fixed
- Drain start is now atomic: the "already running" check and the move creation happen in one locked transaction, so two concurrent drains of the same space can no longer both start.
- An instantly-completed (empty) drain now fires `MoveCompleted` like a worked drain.
- `FileStored` now fires on deduplicated stores too, with `deduplicated: true`.

### Added
- Tests for concurrent-drain refusal, missing-target mirror jobs, and drain event parity.

## v0.1.0 - 2026-12-03

### Added
- First public cut: storage spaces (local, R2, B2, generic S3, Google Drive, Telegram) with encrypted credentials, priority fill order, live health checks with test gating, automatic write/read failover, per-space usage with capacity warnings, mirroring, background drains, content-addressed dedup, `makhzan:health` and `makhzan:usage` commands, EN + AR docs.
