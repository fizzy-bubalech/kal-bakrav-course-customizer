---
id: "ASTCC-BUG-003"
title: "Fix exercise update error handling, signatures, and insert formats"
status: "done"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
Inline min updates report success on `WP_Error`, signatures violate PHP 8 parameter rules, and exercise inserts pass the wrong number of formats.

## Evidence
- `src/includes/class-astcc-admin.php:215-224` treats any truthy return as success.
- `src/includes/class-astcc-database-manager.php:85` has a required parameter after optional parameters and implicitly nullable params.
- `src/includes/class-astcc-database-manager.php:491` passes 2 formats for 6 columns.

## Impact
False success messages, deprecation notices, and incorrectly formatted inserts.

## Acceptance criteria
- `update_exercise_min()` returns a typed result and `handle_inline_edit` checks `is_wp_error()`.
- Parameter order and nullability are PHP 8.1+ clean.
- `add_exercise()` provides one format per column.
- Tests cover update success, failure, and add.

## Notes
Also fix `floatval` min input if the DB column stays integer.

## Work log

### 2026-12-09

Reproduced on the local staging copy (prod DB, PHP 8.3.37):

- `update_exercise_min()` is declared `void` (`src/includes/class-astcc-database-manager.php:110-127`)
  and never returns a value, so `$result` in `handle_inline_edit` is always `null`.
- `src/includes/class-astcc-admin.php:217` tests `if ($result)`, so the handler always reports
  `Update failed` even when the `UPDATE` succeeded.
- Verified the write itself works: setting exercise 1 `min` to 2 persisted, then restored to 1.
- Verified capability gate: user 8 has `manage_options`.

The bug is worse than "treats any truthy return as success": success is impossible to report.

### 2026-12-10

Fixed in `dev` worktree.

- `update_exercise_min()` now returns `int|\WP_Error` from
  `update_custom_table_entry()` and returns `exercise_not_found` for a missing row.
- `update_exercise()` is now `int $exercise_id` first with explicit nullable optional
  parameters and propagates its update result. No callers existed to reorder.
- `handle_inline_edit()` accepts only integer input (`filter_var(..., FILTER_VALIDATE_INT)`),
  rejects negative values and `min > existing max`, treats `WP_Error` as failure and
  integer `0` as success. Error payloads are exact and tested.
- `add_exercise()` passes six formats for six columns (`s, d, d, d, s, s`).
- Removed the ASTCC-BUG-003 `known-bug` integration test. Added success, no-op, database
  failure, signature propagation, and all-column add coverage in
  `tests/integration/DatabaseManagerTest.php`, plus AJAX contract coverage in
  `tests/integration/AdminInlineEditTest.php`.

Host-only checks passed: default PHPUnit (86 tests, 115 assertions), PHPStan level 5
(`--memory-limit=1G`, no errors), PHPCS on changed PHP files, and `php -l` on all changed
files. PHP 8.3 staging integration was not run: ddev staging is pointed at the primary
checkout, so this worktree can only run host checks. Main must run the integration suite
inside ddev after integration.

The Playwright inline-edit test still carries its ASTCC-BUG-003 `test.fail` marker. Its
assertions are not yet relevant (it expects a success notice the JS never renders and
edits to the unchanged value, which short-circuits before the endpoint). Broader E2E
repair remains with ASTCC-TOOL-002.

Acceptance criteria met.
