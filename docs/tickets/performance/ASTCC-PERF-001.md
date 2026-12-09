---
id: "ASTCC-PERF-001"
title: "Stop per-request migrations/ALTER TABLE and add indexes"
status: "open"
priority: "p1"
type: "perf"
area: "db"
milestone: "performance"
created: "2026-12-09"
updated: "2026-12-09"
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

<!-- Add dated notes here. -->
