---
id: "ASTCC-BUG-002"
title: "Fix strval() fatals and expression function handling"
status: "open"
priority: "p0"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
Expression result formatting calls `strval()` with two arguments, which throws on PHP 8, and the documented `int()`/function path is dead code.

## Evidence
- `src/includes/class-astcc-expression-evaluator.php:252,332` calls `round(strval($value, 0))`.
- `src/includes/class-astcc-expression-evaluator.php:162-199` defines `handle_function_call()` but never calls it.
- `src/includes/class-astcc-expression-evaluator.php:310` has empty `format_int()`.
- README documents `int(EXPRESSION)` support.

## Impact
Fatal `ArgumentCountError` on expression render; documented feature does not work.

## Acceptance criteria
- Use `round((float) $value)` for numeric values and preserve non-numeric handling.
- `int()` either works or is removed from docs and code.
- Unit tests cover numeric, string, null, and invalid values.

## Notes
Related to ASTCC-BUG-014.

## Work log

<!-- Add dated notes here. -->
