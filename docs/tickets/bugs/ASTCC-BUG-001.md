---
id: "ASTCC-BUG-001"
title: "Fix namespaced WP_Error/Exception usage and undefined $wpdb"
status: "open"
priority: "p0"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Database manager uses `WP_Error`, `Exception`, and `$wpdb` without the global namespace, causing fatals or missed catches.

## Evidence
- `src/includes/class-astcc-database-manager.php:141,146,151,165,170` uses unqualified `WP_Error` inside `namespace CourseCustomizer`.
- `src/includes/class-astcc-database-manager.php:169` catches unqualified `Exception`.
- `src/includes/class-astcc-database-manager.php:233` references undefined `$wpdb`.

## Impact
Fatal errors on invalid table/data/update paths; catch blocks never catch global exceptions.

## Acceptance criteria
- Use `\WP_Error`, `\Exception`, or import them.
- Use `$this->wpdb->last_error`.
- Unit tests cover invalid table, empty data, and failed update paths.

## Notes
P0 because error paths are reachable from admin actions.

## Work log

<!-- Add dated notes here. -->
