---
id: "ASTCC-BUG-008"
title: "Fix admin results add/edit and display"
status: "open"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Admin result creation coerces everything to integers, uses a datetime-local value directly, and the results table has incorrect type formatting and escape assumptions.

## Evidence
- `src/admin/partials/course-customizer-results-display.php:40,44` uses number input and `datetime-local`.
- `src/includes/class-astcc-admin.php:256` calls `intval($_POST['result'])`.
- `src/admin/js/course-customizer-results.js:64` calls `formatResult(result.exercise_type)` incorrectly.
- `src/admin/js/course-customizer-results.js:121` and `src/includes/js/user-results-table.js:122` assume string input.

## Impact
Cannot add TEXT/TIME results; dates may be rejected; time display wrong; null/number crash.

## Acceptance criteria
- Result input supports the selected exercise type.
- `datetime-local` is converted to `Y-m-d H:i:s`.
- Type column renders the exercise type directly.
- `escapeHtml` handles null/number.
- Tests cover all three exercise types.

## Notes
Related to ASTCC-BUG-005.

## Work log

<!-- Add dated notes here. -->
