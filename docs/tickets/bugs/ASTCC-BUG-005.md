---
id: "ASTCC-BUG-005"
title: "Fix is_time data selection and time chart/table formatting"
status: "open"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Queries used by charts and admin tables do not select `is_time`, so time results are treated as plain numbers.

## Evidence
- `src/includes/class-astcc-data-visualization.php:68` reads `is_time` from a result row.
- `src/includes/class-astcc-database-manager.php:826` selects only `result`, `result_date`, `exercise_type`.
- `src/includes/class-astcc-database-manager.php:793` selects `exercise_type` but not `is_time`.
- `src/admin/js/course-customizer-results.js:63-64` uses `result.is_time` and misuses `formatResult`.

## Impact
Time charts are always empty/regular and time values show as raw seconds.

## Acceptance criteria
- Use `exercise_type === 'TIME'` consistently, or select `is_time` everywhere.
- Time charts and admin tables render HH:MM:SS.
- Tests cover COUNT, TIME, and TEXT results.

## Notes
Prefer `exercise_type`; `is_time` is legacy.

## Work log

<!-- Add dated notes here. -->
