---
id: "ASTCC-BUG-005"
title: "Fix is_time data selection and time chart/table formatting"
status: "done"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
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

- 2026-12-10: Used `exercise_type` as the source of truth; `is_time` stays legacy.
  - `src/includes/class-astcc-data-visualization.php:65` reads the result row
    `exercise_type` instead of the missing `is_time`.
  - TIME chart values are total seconds and the y-axis tick renders `HH:MM:SS`
    (`src/includes/class-astcc-data-visualization.php:83`, `:193`).
  - `src/includes/class-astcc-database-manager.php:1149` selects
    `e.exercise_type` for `get_filtered_user_results`; `get_filtered_results`
    and `get_exercises_results` already selected it.
  - `src/admin/js/course-customizer-results.js:88` formats results by
    `exercise_type`; the Type column uses `escapeHtml` (`:89`).
  - `src/includes/js/user-results-table.js:102` formats by `exercise_type`.
  - Both formatters guard TIME input and use integer arithmetic for `HH:MM:SS`,
    including hours above 24 (`src/admin/js/course-customizer-results.js:12`,
    `src/includes/js/user-results-table.js:12`).
  - `src/includes/class-astcc-admin.php:130` derives the legacy `is_time` flag
    from `exercise_type === TIME`.
- Added `tests/integration/ResultShapeTest.php` for COUNT, TIME, and TEXT
  result shapes across the admin, chart, and user queries.
- Added `tests/node/results-formatting.test.js` for TIME/COUNT/TEXT formatting,
  `HH:MM:SS` above 24h, bad input guards, and numeric/null escaping.
- Checks: PHPUnit 106 tests OK, PHPStan OK, PHPCS OK, Node 20 tests OK,
  `roadmap --validate` OK, Python ticket tests 27 OK.
- Integration suite was not run: the ddev staging site and Docker socket are
  unavailable in this environment. Run `tests/integration/ResultShapeTest.php`
  on staging before release.
