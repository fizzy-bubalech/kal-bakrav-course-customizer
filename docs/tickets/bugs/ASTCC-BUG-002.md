---
id: "ASTCC-BUG-002"
title: "Fix strval() fatals and expression function handling"
status: "done"
priority: "p0"
type: "bug"
area: "backend"
milestone: "correctness"
created: "2026-12-09"
updated: "2026-12-10"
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

### 2026-12-10

- Confirmed `fetch_variables_from_db()` and `format_result()` both called two-argument
  `strval()`, and `handle_function_call()`/`format_int()`/`test_output()` were dead.
- Removed every `strval()` use from the expression evaluator, plus the dead function
  helpers and the `$format_int` process mode.
- TEXT results now stay strings, including numeric-looking values such as `'00123'`.
  COUNT/TIME results round through `(float)`; non-numeric COUNT/TIME values throw an
  `Exception` naming the variable and exercise type.
- `format_result()` now returns `'1'`/`'0'` for booleans, `''` for null or unsupported
  values, non-numeric strings unchanged, and float-rounded values for numeric results.
  TIME rejects zero, negative, and non-numeric input as `Invalid time`; durations over
  24 hours keep the existing wrap behaviour for ASTCC-BUG-014.
- `evaluate_expression()` now lets `SyntaxError`/`Exception` escape; `process_expression()`
  remains the rendering and catch path.
- `has_function_call()` now strips escaped single- and double-quoted strings before
  detection and no longer accepts an ignored allowlist. Quoted `call (me)` is covered by
  regression test.
- Added data-provider tests for numeric, string, null, bool, invalid, TIME 330/0/'hello',
  invalid syntax, constant predicate, TEXT preservation, and non-numeric COUNT failure.
  Removed the `strval` known-bug source-policy check.
- Added `format_result` to the fuzz targets and corrected the reported call count.
- Results on PHP 8.5.13: PHPUnit 76 tests / 103 assertions passed; PHPStan level 5 no
  errors; PHPCS clean; all PHP files pass `php -l`; `git diff --check` clean.
- Fuzz: fixed seed 20261210, 10000 iterations / 40000 calls, no crashes; randomized seed
  5013893704069492473, 10000 iterations / 40000 calls, no crashes.
- `roadmap --validate` and `next` checked. PHP 8.3 staging verification remains for the
  integrating main session because the ddev plugin symlink targets the primary checkout.

### 2026-12-10 (review follow-up)

- Escaped final non-time string output with WordPress `esc_html()` to prevent stored XSS
  from TEXT results. Raw TEXT values remain unchanged in variables for comparisons; only
  the rendered result is escaped. Float, bool, null, and TIME contracts are unchanged.
- Unit tests alias `esc_html()` to real `htmlspecialchars()` behaviour and assert that
  `<script>alert(1)</script>` renders as `&lt;script&gt;alert(1)&lt;/script&gt;`.
  A TEXT comparison test proves raw values are used before final escaping.
- Replaced the regex function check with Symfony `ExpressionLanguage::parse()` and a
  recursive `contains_function_node()` AST walk. It rejects `FunctionNode` anywhere in
  the tree, including nested `constant(enum(...))`, while allowing arithmetic,
  name nodes, and quoted `call (me)` text.
- Moved the function check inside `process_expression()`'s `try` block, so malformed
  separator variants such as `constant/**/(...)` render a `SyntaxError` message instead
  of escaping the catch path. Added separator, nested-call, and whitespace-call tests.
- Review test results on PHP 8.5.13: PHPUnit 85 tests / 114 assertions passed; PHPStan
  level 5 no errors; PHPCS clean; all PHP files pass `php -l`; `git diff --check` clean.
- Review fuzz: fixed seed 20261210, 10000 iterations / 40000 calls, no crashes;
  randomized seed 6091116093839057541, 10000 iterations / 40000 calls, no crashes.
