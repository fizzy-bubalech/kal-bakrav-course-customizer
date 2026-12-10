---
id: "ASTCC-SEC-009"
title: "Block arbitrary function calls in expression evaluation"
status: "done"
priority: "p0"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-10"
updated: "2026-12-10"
---
## Summary

Symfony ExpressionLanguage exposes `constant()` by default. Authors who can publish the
`[eval]` shortcode can test prefixes of `DB_PASSWORD`, WordPress keys, and other constants,
returning each answer as a numeric expression result.

## Evidence

- `src/includes/class-astcc-expression-evaluator.php:34` registers `[eval]` on post content.
- `src/includes/class-astcc-expression-evaluator.php:284-300` constructs the default evaluator
  without a function allowlist.
- Safe proof with `constant("PHP_VERSION") matches "/^8/" ? 1 : 0` returned `1`.

## Acceptance criteria

- Reject all function calls before expression evaluation; arithmetic and exercise variables remain.
- Apply the guard in the public evaluation path as well as shortcode processing.
- Regression tests prove `constant()` cannot read a canary constant.
- Document the restricted expression language.

## Work log

### 2026-12-10

- Confirmed the full shortcode path with a harmless PHP version predicate.
- Started a default-deny function policy and regression coverage.
- Rejected function calls in both shortcode and public evaluation paths.
- Regression tests cover a canary `constant()` payload and unchanged arithmetic.
- Registered all other new audit findings as SEC-008/010/011, BUG-015 through BUG-020,
  and TOOL-007 so the source-of-truth tracker covers the full report.
- Passed 41 PHPUnit tests with 43 assertions, PHPStan, PHPCS, syntax, and `git diff --check`
  on host PHP 8.5.13. PHP 8.3 staging verification remains pending.
