---
id: "ASTCC-SEC-001"
title: "Remove debug logging and PII leaks"
status: "open"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Remove debug logging that writes request payloads, answers, nonces, and expression data to the PHP error log.

## Evidence
- `src/course-customizer-php8.1.php:309-311` logs full `$_POST` and nonce validity.
- `src/includes/class-astcc-quiz-handler.php:63,96,100,106,112,116,123` logs expressions and regex matches.
- `src/includes/class-astcc-database-manager.php:221,233,449,466,590,733` logs SQL and state.
- `src/includes/class-astcc-shortcodes.php:60` logs redirect URLs.
- `src/course-customizer-php8.1.php:203,449,453` logs course and quiz IDs.
- `src/uninstall.php:13` logs table drops.

## Impact
Student answers, nonces, and expression values leak into logs, backups, and log-shipping systems.

## Acceptance criteria
- No `error_log()` of request bodies, answers, nonces, or expressions.
- Any diagnostics are gated behind `WP_DEBUG` and redact values.
- `grep -rn error_log src --include='*.php'` is reviewed and justified.

## Notes
Part of P0 security hardening.

## Work log

<!-- Add dated notes here. -->
