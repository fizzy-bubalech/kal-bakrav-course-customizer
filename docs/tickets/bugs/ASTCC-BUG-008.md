---
id: "ASTCC-BUG-008"
title: "Fix admin results add/edit and display"
status: "done"
priority: "p1"
type: "bug"
area: "frontend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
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

- 2026-12-10: Replaced `intval()` result coercion with `ASTCC_Utilities::validate_result_for_exercise()` using the selected exercise's type and bounds. COUNT stays an integer, TIME converts MM:SS/HH:MM:SS to seconds, and TEXT uses the shared sanitizer.
- 2026-12-10: Added existence checks for the selected user and exercise, plus strict `Y-m-d\TH:i` to `Y-m-d H:i:s` conversion with `wp_timezone()`. Invalid values fail before `add_result()`.
- 2026-12-10: Add/edit outcome now renders `add_settings_error()` notices in the results partial. The result field is text with helper text, and the `is_metric` checkbox plus nonce/capability checks are preserved.
- 2026-12-10: Added `tests/integration/AdminResultsEntryTest.php` for COUNT, TIME, TEXT, out-of-range, invalid date, unknown user, and unknown exercise. Failure cases assert no row is inserted; fixtures are cleaned in `finally`.
- 2026-12-10: Local checks passed: PHPUnit 113 tests, Node 20 tests, PHPStan, PHPCS, PHP syntax, `git diff --check`. The real PHP 8.3 staging integration suite and admin smoke remain for the main session.
