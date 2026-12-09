---
id: "ASTCC-TOOL-002"
title: "Add CI gates, tests, linting, and dependency requirements"
status: "open"
priority: "p1"
type: "chore"
area: "ci"
milestone: "tooling"
created: "2026-12-09"
updated: "2026-12-09"
---
## Summary
There are no tests, no PHPCS/PHPUnit config, no PR CI, and the release workflow has no verification step.

## Evidence
- `.distignore` references `phpcs.xml.dist`, `phpunit.xml.dist`, `tests`, `bin`, and `workflow-scripts` that do not exist.
- `.github/workflows/release.yml` builds and releases without lint/test.
- `src/composer.json` lacks `ext-*` requirements needed by PhpSpreadsheet.
- README claims WordPress 5.0+, but `%i` in `src/includes/class-astcc-database-manager.php:271` needs WP 6.2+.

## Impact
Regressions ship directly; dependencies fail on hosts missing extensions.

## Acceptance criteria
- PHPCS and PHPUnit configs exist and run in CI.
- PR workflow runs `composer validate`, lint, and tests.
- Release workflow requires the checks before zipping.
- `composer.json` declares required PHP extensions and minimum WP/PHP versions.
- README minimums corrected.

## Notes
Start with a minimal smoke test suite.

## Work log

<!-- Add dated notes here. -->
