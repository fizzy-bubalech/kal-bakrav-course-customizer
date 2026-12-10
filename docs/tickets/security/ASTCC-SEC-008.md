---
id: "ASTCC-SEC-008"
title: "Require opt-in before deleting data on uninstall"
status: "open"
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
