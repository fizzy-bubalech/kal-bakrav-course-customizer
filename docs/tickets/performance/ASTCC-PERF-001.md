---
id: "ASTCC-PERF-001"
title: "Stop per-request migrations/ALTER TABLE and add indexes"
status: "done"
priority: "p1"
type: "perf"
area: "db"
milestone: "performance"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
Every request runs schema checks, and `add_exercise_type_column()` runs an unconditional `ALTER TABLE`. Core query indexes are missing.

## Evidence
- `src/course-customizer-php8.1.php:132-134` calls migrations on every request.
- `src/includes/class-astcc-database-manager.php:227-249` runs `change_result_datatype_in_result_table()` every time.
- `src/includes/class-astcc-database-manager.php:184-191` runs `INFORMATION_SCHEMA` lookups 3x per request.
- Missing indexes on `results(user_id, exercise_id, result_date)` and `exercises(exercise_name)`.

## Impact
Unnecessary DDL and metadata queries on every page load; slow result and exercise lookups as data grows.

## Acceptance criteria
- Migrations run on activation and version change only.
- No DDL on front-end or normal admin requests.
- Indexes added through a versioned migration.
- Query timings before/after recorded.

## Notes
Highest-impact performance fix.

## Work log

### 2026-12-10 — indexes and upgrade gate implemented

- `ASTCC_Database_Manager::DB_VERSION` is now `2`. Activation and the legacy versioned upgrade both run the same schema routine, and BUG-004's no-per-request gate stays intact.
- Added `KEY astcc_results_user_exercise_date (user_id, exercise_id, result_date, result_id)` and nonunique `KEY astcc_exercises_name (exercise_name)` to the activation schema.
- `ensure_required_indexes()` checks `SHOW INDEX` per index and only runs `ALTER TABLE ... ADD INDEX` when the index is missing. dbDelta-created indexes are not duplicated. An index failure returns false, so the version option is not updated.
- Duplicate exercise names remain legal: the name index is explicitly nonunique.
- Regression coverage: unit index add/skip/failure tests, static activation-schema assertions, integration index definition, missing-index upgrade, idempotency, current-version no-metadata-query, and `EXPLAIN` query-plan tests.
- Local checks passed: default PHPUnit (105 tests), PHPStan, PHPCS, `php -l`, Python ticket tests, roadmap validation.
- Remaining acceptance criterion: record actual before/after query timings on the PHP 8.3 staging site. Main will run that benchmark after integration; no timing is claimed here. Ticket stays in-progress until those numbers are recorded.

### 2026-12-10 — integration test-contract correction

- PHP 8.3 integration run exposed an assertion bug in `tests/integration/IndexMigrationTest.php`, not a product defect.
- The test checked `Non_unique = '0'` on the results index row and attached the duplicate-name message there. Correct contract: both the results lookup index and the exercises name index have `Non_unique = '1'`.
- Test now asserts nonunique on each index row separately. The duplicate-exercise-name legality assertion inspects the exercises index. Product schema unchanged.

### 2026-12-10 — PHP 8.3 staging benchmark and closeout

- Integrated commit `64b324e9`; PHP 8.3 integration suite passed: 44 tests, 190 assertions.
- Environment: PHP 8.3.37, MariaDB 10.6.
- Benchmark: one run, 2,000 iterations per query on staging. Directional evidence, not a guaranteed production latency.
- Latest result lookup: before 407.252ms, after 225.330ms (44.7% faster).
- Exercise name lookup: before 296.119ms, after 164.453ms (44.5% faster).
- Query plans: before, the result lookup used `ini_fk_user` plus a filesort and the exercise lookup used an `ALL` scan. After, both use the `astcc_*` indexes and the result lookup has no filesort.
- Installed `DB_VERSION` is `2`. Index definitions match `[user_id, exercise_id, result_date, result_id]` and `[exercise_name]`.
- All acceptance criteria are met. Ticket closed.
