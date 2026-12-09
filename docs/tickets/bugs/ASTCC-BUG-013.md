---
id: "ASTCC-BUG-013"
title: "Fix destructive quiz-statistic helpers, missing LIMIT, and transactions"
status: "open"
priority: "p2"
type: "bug"
area: "db"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Quiz-statistic helpers write sentinel values and delete whole rows, and result reads/inserts lack safety limits.

## Evidence
- `src/includes/class-astcc-database-manager.php:446-469` writes literal `invalid` into `answer_data`.
- `src/includes/class-astcc-database-manager.php:689-703` deletes statistic and ref rows.
- `src/includes/class-astcc-database-manager.php:553-568` lacks `LIMIT 1`.
- `src/includes/class-astcc-database-manager.php:373-393` has no transaction.

## Impact
Data loss and ambiguous state; partial writes.

## Acceptance criteria
- Destructive methods are documented and only called from explicit admin paths.
- `LIMIT 1` on latest-result queries.
- Multi-row inserts use a transaction.
- Tests cover failure rollback.

## Notes
Verify these helpers are still used before refactoring.

## Work log

<!-- Add dated notes here. -->
