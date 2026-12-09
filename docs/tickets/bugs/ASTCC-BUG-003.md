---
id: "ASTCC-BUG-003"
title: "Fix exercise update error handling, signatures, and insert formats"
status: "open"
priority: "p1"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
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
