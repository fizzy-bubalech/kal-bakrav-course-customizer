---
id: "ASTCC-SEC-004"
title: "Remove debug HTML comments that leak expressions and metric values"
status: "done"
priority: "p1"
type: "security"
area: "backend"
milestone: "security-hardening"
created: "2026-12-09"
updated: "2026-12-10"
---
## Summary
Expression evaluation emits debug HTML comments containing expressions, variable names, and resolved values into every rendered page.

## Evidence
- `src/includes/class-astcc-expression-evaluator.php:87-120` builds and returns `<!-- Debug: ... -->` comments.

## Impact
Any visitor can view source and see expression syntax and the learner's latest metric values.

## Acceptance criteria
- No debug comments in normal output.
- If diagnostics exist, they are `WP_DEBUG` plus capability gated and never include values.
- Tests assert output contains no `Debug:` or expression strings.

## Notes
Related to ASTCC-SEC-001.

## Work log

### 2026-12-10

- Removed the debug assembly from `process_expression()`, including the expression,
  variable, value, time-based, result, and error HTML comments. No diagnostics remain
  in the rendering path.
- Expression rendering now returns only the formatted result on success. Function
  rejection keeps `Error: Function calls are not supported.`; syntax errors return
  `Error: Invalid expression syntax.`; other evaluation failures return
  `Error: Unable to evaluate expression.` No expression text, variable name, metric
  value, exception message, or HTML comment reaches the client.
- Preserved BUG-002 AST default-deny function validation, raw TEXT comparisons, final
  `esc_html()` output escaping, numeric rounding, and TIME formatting.
- Added unit tests for generic syntax and evaluation errors, plus a rendered-output test
  proving the raw expression, variable name, and secret metric value are absent while
  the computed result still renders. Removed the ASTCC-SEC-004 `known-bug` group so the
  no-debug-HTML source policy runs in the default suite.
- Results on PHP 8.5.13: PHPUnit 89 tests / 124 assertions passed, including the SEC-004
  source-policy test; PHPStan level 5 no errors; PHPCS clean; changed PHP files pass
  `php -l`; `git diff --check` clean.
- Fuzz: fixed seed 20261210, 10000 iterations / 40000 calls, no crashes; randomized seed
  2958182901674049692, 10000 iterations / 40000 calls, no crashes.
- `roadmap --validate` passed. PHP 8.3 staging verification remains for the integrating
  main session because the ddev plugin symlink targets the primary checkout.
