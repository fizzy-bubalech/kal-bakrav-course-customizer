---
id: "ASTCC-SEC-008"
title: "Require opt-in before deleting data on uninstall"
status: "done"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Uninstalling the plugin unconditionally drops both custom tables. The documented behavior
contract requires an explicit keep-data versus remove-data choice.

## Evidence

- `src/uninstall.php:9-17` drops `results` and `exercises` whenever WordPress uninstalls the plugin.
- `tests/static/SourcePolicyTest.php` already refers to this ticket ID.

## Acceptance criteria

- Default uninstall preserves all student results and exercises.
- Data is deleted only after an explicit persisted administrator opt-in.
- Cleanup removes plugin options and per-user redirect state as required by ASTCC-SEC-007.
- Tests cover both keep-data and remove-data paths.

## Work log

### 2026-12-10

- Registered the previously undocumented finding from the source-policy test.
- Default uninstall now preserves `results` and `exercises`. Data removal requires the
  persisted option `astcc_uninstall_delete_data` to be exactly `true`, `1`, or `'1'`.
- Added the opt-in checkbox to the existing Course Customizer main settings page. The
  form uses the `manage_options` capability and nonce action `astcc_uninstall_settings`.
  The option is stored with autoload disabled.
- Uninstall always removes `astcc_db_version`, the opt-in option, the activation notice
  transient, `astcc_submission_*` lock options, and `quiz_completion_redirect_*` per-user
  options. Only an enabled opt-in runs
  `DROP TABLE IF EXISTS {prefix}results, {prefix}exercises`.
- Added `tests/unit/UninstallPolicyTest.php`. It uses a fake `$wpdb` query log and stubs
  `get_option`/`delete_option`/`delete_transient`; WordPress is not loaded, so no SQL
  reaches the staging main tables. Keep, explicit `'0'`, and explicit `'1'` paths are
  covered. Removed the `known-bug` group from the source-policy guard and strengthened
  it to require the opt-in form, capability, nonce, and conditional drop.
- Verification on host PHP 8.5.13: PHPUnit 129 tests / 274 assertions, PHPStan, PHPCS,
  roadmap validation, and `git diff --check` pass. PHP 8.3 staging verification remains
  pending.
