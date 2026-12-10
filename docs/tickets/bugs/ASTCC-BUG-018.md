---
id: "ASTCC-BUG-018"
title: "Sort numeric results numerically"
status: "open"
priority: "p2"
type: "bug"
area: "db"
milestone: "correctness"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Results are stored as TEXT and sorted directly, so COUNT and TIME values use lexical order.

## Evidence

- `src/includes/class-astcc-database-manager.php:793-804` sorts the admin result query.
- `src/includes/class-astcc-database-manager.php:960-972` repeats the ordering in the user query.

## Acceptance criteria

- COUNT and TIME sort numerically in both queries.
- TEXT remains lexical and all existing order allowlists stay enforced.
- Integration fixtures distinguish `"2"`, `"10"`, TIME, and TEXT ordering.

## Work log

### 2026-12-10

- Registered the additional correctness finding from independent review.
