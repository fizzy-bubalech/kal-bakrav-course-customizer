---
id: "ASTCC-BUG-001"
title: "Fix namespaced WP_Error/Exception usage and undefined $wpdb"
status: "done"
priority: "p0"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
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

### 2026-12-10

- Qualified all five `new WP_Error` calls as `new \WP_Error`
  (`src/includes/class-astcc-database-manager.php:146,151,156,170,175`) and replaced the
  namespaced `catch (Exception)` with `catch (\Throwable)` (`:174`).
- Gave `update_custom_table_entry` a typed `int|\WP_Error` return (`:132`).
- Escaped the literal table name in `SHOW TABLES LIKE` with `$wpdb->esc_like()`
  (`:143`). Verified against the staging MariaDB 10.6 database.
- Confirmed no undefined `$wpdb` remains in the file. The original line-233 reference was
  already removed by ASTCC-SEC-001 commit `0f8b149f`; `change_result_datatype_in_result_table()`
  now returns `false` without reading `$wpdb->last_error` (`:231-239`).
- Removed the now-stale PHPStan baseline entries for the namespaced `Exception`,
  the namespaced `WP_Error`, and the undefined `$wpdb`.
- Added integration coverage for `invalid_table`, `invalid_data`, `invalid_where`,
  `update_failed` with the database `last_error`, and a `\Throwable` testbed that injects a
  throwing `$wpdb` double without widening the constructor API
  (`tests/integration/DatabaseManagerTest.php:73-177`). Fixtures clean up in `finally`.
- Removed only the `known-bug` guard from `test_wp_error_is_fully_qualified`
  (`tests/static/SourcePolicyTest.php:105`), so the source-policy check is now required.
- Verification:
  - Default PHPUnit on host PHP 8.5.13: 59 tests, 82 assertions, OK.
  - Integration on staging PHP 8.3.37 / MariaDB 10.6:
    `ASTCC_ALLOW_DESTRUCTIVE_TESTS=1 WP_ENVIRONMENT_TYPE=staging` via `tests/integration/run.sh`:
    21 tests, 82 assertions, OK.
  - PHPStan: no errors. PHPCS: clean. `php -l`: clean for all changed PHP files.
- ASTCC-BUG-003 remains open: the `update_exercise_min` return contract is unchanged here.
