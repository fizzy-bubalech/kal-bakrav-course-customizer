---
id: "ASTCC-BUG-004"
title: "Fix database schema and migration correctness"
status: "done"
priority: "p1"
type: "bug"
area: "db"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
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

### 2026-12-10

- Inspected the real schema in `/home/ast/astcc-export/prod.sql.gz` (the ddev staging
  service is stopped and the docker socket is not accessible from this account). The
  current tables match production:
  `exercises` has `min int(5) DEFAULT 1`, `max int(5) DEFAULT 86400`,
  `exercise_type varchar(10) DEFAULT 'COUNT'`, `exercise_description varchar(300) DEFAULT ''`;
  `results.result` is `text DEFAULT NULL`. No `astcc_db_version` option exists yet, so
  production will upgrade once.
- Activation now writes the full current schema
  (`src/includes/class-astcc-database-manager.php:105-143`) and registers the shared
  success-gated install routine (`src/course-customizer-php8.1.php:85-92`).
- Added integer version tracking with option `astcc_db_version`
  (`src/includes/class-astcc-database-manager.php:30-31`). `maybe_upgrade_schema()` reads
  the option and returns before any schema query when current (`:66-76`). Activation and
  upgrades both call `run_schema_upgrade()` (`:79-99`); the version is stored only after
  every step succeeds.
- Removed the three per-request migration calls from `init_hooks()`
  (`src/course-customizer-php8.1.php:135`).
- `add_column()` now allowlists `exercises`/`results`, validates identifier syntax, omits
  size for `NO_SIZE_TYPES` (`TEXT`, `BLOB`, and the existing date/tiny types), keeps
  backed-enum defaults quoted, and returns `bool` (`:255-307`).
- `change_result_datatype_in_result_table()` checks the current type and returns without
  `ALTER TABLE` when it is already `text`; it reports `bool` and keeps `DEFAULT NULL`
  (`:309-329`).
- Replaced the broad source-policy migration regex with an `init_hooks()`/constructor
  body check, so the versioned upgrade may call helpers but request initialization may not
  (`tests/static/SourcePolicyTest.php:149-165`). Added activation-schema column assertions
  (`:167-180`). Removed the `known-bug` group from the migration guard.
- Replaced the direct-helper integration test with version-gated behaviour assertions:
  current version makes no schema queries, a missing version runs exactly one successful
  upgrade and stores the version, an existing column add is idempotent, the result type
  check does not run a redundant `ALTER`, and the current tables contain every column
  (`tests/integration/MigrationQueriesTest.php:43-160`). Options are restored in
  `tearDown`/`finally`.
- Added runnable unit coverage for version gating, failed upgrades, identifier/table
  allowlisting, text size omission, enum defaults, and result datatype decisions
  (`tests/unit/DatabaseSchemaTest.php`).
- No ASTCC-PERF-001 indexes were added. ASTCC-BUG-001/SEC-001 update, logging, and
  error-handling behavior is unchanged.
- Verification on host PHP 8.5.13:
  - Default PHPUnit: 100 tests, 155 assertions, OK.
  - `--group known-bug`: 5 expected failures remain for other tickets; the migration guard
    is no longer among them.
  - PHPStan: no errors. PHPCS: clean. `php -l`: clean for all changed PHP files.
  - `python3 scripts/tickets.py roadmap --validate`: OK (45 tickets, schema version 2).
  - Python roadmap unit tests: 27 tests, OK.
- Integration suite was not run from this worktree because the ddev staging service is
  stopped and docker access is unavailable. The required PHP 8.3/macOS-independent
  staging verification remains for the main session.
