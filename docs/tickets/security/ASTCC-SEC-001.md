---
id: "ASTCC-SEC-001"
title: "Remove debug logging and PII leaks"
status: "done"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-10"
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

### 2026-12-10

- Removed all 22 first-party `error_log()` calls from request handlers, quiz mapping,
  expression handling, redirects, database operations, and uninstall.
- Removed the browser console statement that serialized submitted answers.
- The only remaining `error_log()` match is third-party vendor build tooling, excluded from
  the first-party source policy.
- Promoted the source-policy check into the default suite and broadened it to reject every
  first-party PHP `error_log()` call.
- Passed 46 PHPUnit tests with 52 assertions, PHPStan, PHPCS, syntax, and diff checks on
  host PHP 8.5.13. Staging log verification remains part of the E2E repair work.
