---
id: "ASTCC-PERF-002"
title: "Paginate unbounded queries, remove N+1, and cache lookups"
status: "open"
priority: "p2"
type: "perf"
area: "db"
milestone: "performance"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Admin and visualization paths load all rows, run one query per exercise, and repeat exercise lookups during expression rendering.

## Evidence
- `src/includes/class-astcc-database-manager.php:532-545` loads all results.
- `src/includes/class-astcc-database-manager.php:654-660` loads all users.
- `src/includes/class-astcc-database-manager.php:748-805` has no pagination.
- `src/includes/class-astcc-database-manager.php:824-838` is N+1 per exercise.
- `src/includes/class-astcc-database-manager.php:929` uses leading-wildcard LIKE on TEXT.
- `src/includes/class-astcc-expression-evaluator.php:43-50` re-evaluates on every render.

## Impact
Memory and latency grow with result volume; expression pages repeat identical queries.

## Acceptance criteria
- Admin lists paginate with a bounded page size.
- Exercise results use one aggregate query or a bounded `IN` query.
- Exercise lookups are cached per request and/or via transients.
- Search is scoped and documented.

## Notes
Measure with realistic row counts.

## Work log

<!-- Add dated notes here. -->
