---
id: "ASTCC-BUG-004"
title: "Fix database schema and migration correctness"
status: "open"
priority: "p1"
type: "bug"
area: "db"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Activation schema omits columns that runtime migrations add, and migration helpers contain invalid SQL paths and no version tracking.

## Evidence
- `src/includes/class-astcc-database-manager.php:52-58` creates `exercises` without min, max, exercise_type, or description.
- `src/includes/class-astcc-database-manager.php:193,215` computes `$no_size_types` but never uses it.
- `src/includes/class-astcc-database-manager.php:227-249` changes result datatype on every request.
- `src/course-customizer-php8.1.php:132-134` runs migrations on every request.

## Impact
Schema drift, slow requests, and invalid `ALTER TABLE` for text types.

## Acceptance criteria
- Activation creates the full current schema.
- A `db_version` option drives versioned migrations once per upgrade.
- No `ALTER TABLE` on normal requests.
- Identifiers are fixed/allowlisted; text types omit size.
- Tests cover fresh install and upgrade.

## Notes
Coordinate with ASTCC-PERF-001.

## Work log

<!-- Add dated notes here. -->
